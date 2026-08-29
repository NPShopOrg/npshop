<?php

namespace App\Services\Pipeline;

use App\Models\Game;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registra no catálogo um título cujos artefatos v3 JÁ estão publicados no B2.
 *
 * O cliente termina a publicação sabendo tudo (title id, versão, tipo, tamanho,
 * sha256, nº de chunks, prefixo no B2) — nada disso precisa ser redescoberto
 * varrendo o bucket. Aqui é upsert direcionado: O(1) por título, não O(bucket).
 *
 * Os campos vêm do CNMT decifrado (via install.json), NUNCA do nome do arquivo:
 * um release renomeado gera metadata errada apontando pra artefatos certos. Onde
 * o payload e o metadata.json legado divergirem, o CNMT vence.
 *
 * Regra de não-rebaixar: registro existente com version_int MAIOR nunca é
 * sobrescrito — a resposta vira `unchanged`, igual ao motor de aceitação do
 * fluxo de contribuição.
 */
class TitleRegistrar
{
    public function __construct(
        private ArtifactVerifier $verifier,
        private RepairMarker $repair
    ) {
    }

    /**
     * @param  array<string,mixed>  $t   um item de `titles[]` já validado
     * @return array{title_id:string,action:string,id?:int,reason?:string}
     */
    public function register(array $t, int $userId): array
    {
        $tid     = strtoupper($t['title_id']);
        $baseTid = strtoupper($t['base_title_id']);
        $type    = $t['content_type'];
        $version = (int) ($t['version_int'] ?? 0);
        $b2Path  = rtrim((string) $t['b2_path'], '/');

        // Os dados são um *claim* do cliente: confere contra o B2 antes de gravar.
        $why = $this->verifier->verify($b2Path, $t);
        if ($why !== null) {
            return ['title_id' => $tid, 'action' => 'rejected', 'reason' => $why];
        }

        return match ($type) {
            'base'   => $this->upsertBase($tid, $t, $userId, $b2Path),
            'update' => $this->upsertChild('game_updates', $tid, $baseTid, $version, $t, $b2Path),
            'dlc'    => $this->upsertChild('game_dlcs', $tid, $baseTid, $version, $t, $b2Path),
        };
    }

    /** @param array<string,mixed> $t */
    private function upsertBase(string $tid, array $t, int $userId, string $b2Path): array
    {
        $path = "{$b2Path}/{$tid}.nsp";
        $game = Game::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])->first();
        $created = false;

        // Resolve o nome pela MESMA fonte do resto do catálogo (GameData/titledb),
        // com o display_name do payload só como semente. Sem isto, uma base cujo
        // pipeline não mandou display_name entrava no catálogo com title=titleid,
        // sem ícone — foi o que aconteceu com Rhythm Heaven Groove (0100D9F01D474000).
        // Semeia titledb com nome/editora reais (Control NCA) ANTES de resolver o
        // título — assim resolveTitleByTitleId já enxerga o metadado recém-semeado.
        $this->seedTitledb($tid, $t);
        $resolvedTitle = Game::resolveTitleByTitleId($tid, $this->seedName($t));
        $identified = trim($resolvedTitle) !== ''
            && strcasecmp(trim($resolvedTitle), $tid) !== 0
            && $resolvedTitle !== __('Unknown');

        if (!$game) {
            $game = new Game();
            $game->user_id = $userId;
            $game->titleid = $tid;
            $game->title   = $identified ? $resolvedTitle : $tid;
            $game->console = 'Switch';
            if (Schema::hasColumn('games', 'shared')) {
                $game->shared = 1;
            }
            $game->status = 'active';
            $created = true;
        } elseif ($identified && strcasecmp(trim((string) $game->title), $tid) === 0) {
            // Registro que estava só com o titleid como nome: promove pro nome real.
            $game->title = $resolvedTitle;
        }

        $game->storage_provider = 'b2';
        // Não deixa entrar ATIVO no catálogo sem nome de verdade — um card "0100…"
        // sem ícone é o que o usuário reportou. Fica inativo até o nome resolver
        // (re-registro futuro, ou enriquecimento por titledb, reativa).
        $game->is_active = $identified ? 1 : 0;
        foreach (['url' => $path, 'filename' => "{$tid}.nsp", 'drive_file_id' => $path] as $col => $val) {
            if (Schema::hasColumn('games', $col)) {
                $game->{$col} = $val;
            }
        }
        // Arte mínima garantida: o cliente publicou o ícone real (Control NCA) no padrão do
        // catálogo site/images/<TID>{_icon}.jpg. Aponta image/banner pra lá SÓ se estiverem
        // vazios — nunca sobrescreve arte melhor (tinfoil/eShop) que um propagate já pôs.
        if (!empty($t['has_icon'])) {
            $imgUrl = (string) nps_b2_cdn_url("site/images/{$tid}.jpg");
            if (Schema::hasColumn('games', 'image') && trim((string) $game->image) === '') {
                $game->image = $imgUrl;
            }
            if (Schema::hasColumn('games', 'banner') && trim((string) $game->banner) === '') {
                $game->banner = $imgUrl;
            }
        }

        if (Schema::hasColumn('games', 'fileSize') && !empty($t['file_size'])) {
            $game->fileSize = (int) $t['file_size'];
        }
        if (Schema::hasColumn('games', 'chunked_at')) {
            $game->chunked_at = now();
        }
        // Artefatos novos por cima: sai da fila de reparo.
        $wasMarked = !$created && Schema::hasColumn('games', 'needs_repair_at')
            && !empty($game->needs_repair_at);
        if ($wasMarked) {
            $game->needs_repair_at = null;
            $game->repair_reason   = null;
        }

        $dirty = $created || $game->isDirty();
        $game->save();
        if ($wasMarked) {
            $this->repair->clear($tid, 'base', 'republicado via /pipeline/register-title');
        }

        return [
            'title_id' => $tid,
            'action'   => $created ? 'created' : ($dirty ? 'updated' : 'unchanged'),
            'id'       => (int) $game->id,
        ];
    }

    /** @param array<string,mixed> $t */
    private function upsertChild(
        string $table,
        string $tid,
        string $baseTid,
        int $version,
        array $t,
        string $b2Path
    ): array {
        $path = "{$b2Path}/{$tid}.nsp";
        $existing = DB::table($table)->whereRaw('UPPER(TRIM(program_id)) = ?', [$tid])->first();

        if ($existing) {
            // Nunca rebaixa: versão publicada menor que a registrada não sobrescreve.
            // EXCEÇÃO: registro marcado pra reparo — o que está lá não é confiável,
            // então a mesma versão (ou menor) pode e deve substituir. Ver RepairMarker.
            $marked  = !empty($existing->needs_repair_at);
            $current = (int) ($existing->version_int ?? 0);
            if (!$marked && $version > 0 && $current > $version) {
                return [
                    'title_id' => $tid,
                    'action'   => 'unchanged',
                    'id'       => (int) $existing->id,
                    'reason'   => "registro em v{$current} é mais novo que v{$version}",
                ];
            }

            $update = [
                'storage_provider' => 'b2',
                'url'              => $path,
                'drive_file_id'    => $path,
                'updated_at'       => now(),
            ];
            if (Schema::hasColumn($table, 'chunked_at')) {
                $update['chunked_at'] = now();
            }
            if (!empty($t['file_size'])) {
                if (Schema::hasColumn($table, 'size_bytes')) $update['size_bytes'] = (int) $t['file_size'];
                if (Schema::hasColumn($table, 'fileSize'))   $update['fileSize']   = (string) $t['file_size'];
            }
            if ($table === 'game_updates' && $version > 0) {
                $update['version_int'] = $version;
                $update['version']     = (string) $version;
            }

            if ($marked && Schema::hasColumn($table, 'needs_repair_at')) {
                $update['needs_repair_at'] = null;
                $update['repair_reason']   = null;
            }

            DB::table($table)->where('id', $existing->id)->update($update);
            if ($marked) {
                $this->repair->clear(
                    $tid,
                    $table === 'game_updates' ? 'update' : 'dlc',
                    'republicado via /pipeline/register-title'
                );
            }

            return ['title_id' => $tid, 'action' => 'updated', 'id' => (int) $existing->id];
        }

        $row = [
            'base_title_id'    => $baseTid,
            'program_id'       => $tid,
            'storage_provider' => 'b2',
            'url'              => $path,
            'drive_file_id'    => $path,
            'filename'         => "{$tid}.nsp",
            'created_at'       => now(),
            'updated_at'       => now(),
        ];
        if (Schema::hasColumn($table, 'chunked_at')) {
            $row['chunked_at'] = now();
        }
        if (!empty($t['file_size'])) {
            if (Schema::hasColumn($table, 'size_bytes')) $row['size_bytes'] = (int) $t['file_size'];
            if (Schema::hasColumn($table, 'fileSize'))   $row['fileSize']   = (string) $t['file_size'];
        }
        if ($table === 'game_updates') {
            $row['version_int'] = $version;
            $row['version']     = (string) $version;
        } elseif (Schema::hasColumn($table, 'name')) {
            $row['name'] = $this->displayName($t) ?: $tid;
        }

        $id = (int) DB::table($table)->insertGetId($row);

        return ['title_id' => $tid, 'action' => 'created', 'id' => $id];
    }

    /** @param array<string,mixed> $t */
    private function displayName(array $t): string
    {
        return trim((string) ($t['display_name'] ?? ''));
    }

    /**
     * Semente do nome: prefere o nacp_name (nome real lido do Control NCA) ao
     * display_name (nome do arquivo de release, ruidoso). @param array<string,mixed> $t
     */
    private function seedName(array $t): string
    {
        $nacp = trim((string) ($t['nacp_name'] ?? ''));
        return $nacp !== '' ? $nacp : $this->displayName($t);
    }

    /**
     * Semeia titledb_entries (title/publisher reais do Control NCA) quando ainda
     * não há metadado — é a fonte que o catálogo lê pra nome/editora. Só preenche
     * campos vazios; nunca sobrescreve metadado existente. @param array<string,mixed> $t
     */
    private function seedTitledb(string $tid, array $t): void
    {
        $nacp = trim((string) ($t['nacp_name'] ?? ''));
        $publisher = trim((string) ($t['publisher'] ?? ''));
        if ($nacp === '' && $publisher === '') {
            return;
        }
        if (!Schema::hasTable('titledb_entries')) {
            return;
        }

        $lc = strtolower($tid);
        $existing = DB::table('titledb_entries')->whereRaw('LOWER(titleid) = ?', [$lc])->first(['id', 'title', 'publisher']);
        $now = now();

        if (!$existing) {
            DB::table('titledb_entries')->insert([
                'titleid'    => $lc,
                'title'      => $nacp !== '' ? $nacp : null,
                'publisher'  => $publisher !== '' ? $publisher : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            return;
        }

        $set = [];
        if ($nacp !== '' && trim((string) ($existing->title ?? '')) === '') {
            $set['title'] = $nacp;
        }
        if ($publisher !== '' && trim((string) ($existing->publisher ?? '')) === '') {
            $set['publisher'] = $publisher;
        }
        if ($set !== []) {
            $set['updated_at'] = $now;
            DB::table('titledb_entries')->where('id', $existing->id)->update($set);
        }
    }
}
