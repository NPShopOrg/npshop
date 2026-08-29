<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Sincroniza as flags de conversão v3 (chunked_at) com a realidade dos chunks.
 *   - games.chunked_at         ← games/<titleid>/base/manifest.json
 *   - games.update_chunked_at  ← games/<titleid>/update/manifest.json
 *   - game_dlcs.chunked_at     ← games/<program_id>/dlc/manifest.json
 *
 * A biblioteca usa essas flags pra mostrar "Convertido" / "Parcialmente convertido".
 *
 * IMPORTANTE: os chunks vivem no B2, não no disco local. Manifests locais podem
 * SUMIR (chunkado em outro worker, storage/app/v3 limpo) sem que o jogo tenha
 * deixado de estar convertido. Por isso:
 *   - Rodada padrão/agendada = SET-ONLY: marca o que tem manifest local, NUNCA limpa.
 *   - --prune-stale (opt-in) = limpa flags órfãs, mas SÓ após confirmar que o
 *     manifest também não existe no B2 (fonte autoritativa). Evita a reversão
 *     silenciosa de jogos pra "não convertido" que acontecia antes.
 */
class SyncChunkedFlagCommand extends Command
{
    protected $signature = 'nps:sync-chunked-flag
        {--dry-run : Só conta, não grava}
        {--prune-stale : Limpa flags órfãs (confere ausência no B2 antes de limpar)}';

    protected $description = 'Sincroniza games/game_dlcs chunked_at com os manifests v3 (base/update/dlc)';

    public function handle(): int
    {
        $dry   = (bool) $this->option('dry-run');
        $prune = (bool) $this->option('prune-stale');

        $base   = $this->keysFromManifests('base');    // titleids
        $update = $this->keysFromManifests('update');   // base titleids
        $dlc    = $this->keysFromManifests('dlc');      // program_ids

        $this->info(sprintf(
            'Manifests locais — base: %d | update: %d | dlc: %d%s%s',
            count($base), count($update), count($dlc),
            $dry ? ' [dry-run]' : '',
            $prune ? ' [prune-stale]' : ' [set-only]'
        ));

        if ($dry) {
            return self::SUCCESS;
        }

        $r1 = $this->syncColumn('games', 'titleid', 'chunked_at', 'base', $base, $prune);
        $r2 = $this->syncColumn('games', 'titleid', 'update_chunked_at', 'update', $update, $prune);
        $r3 = $this->syncColumn('game_dlcs', 'program_id', 'chunked_at', 'dlc', $dlc, $prune);

        $this->info(sprintf('base:  marcados %d, limpos %d', $r1[0], $r1[1]));
        $this->info(sprintf('update: marcados %d, limpos %d', $r2[0], $r2[1]));
        $this->info(sprintf('dlc:   marcados %d, limpos %d', $r3[0], $r3[1]));

        // Mudou flag de conversão via DB::table (sem eventos de model) → refresca o badge
        // "Convertido" no catálogo invalidando o cache.
        if (($r1[0] + $r1[1] + $r2[0] + $r2[1] + $r3[0] + $r3[1]) > 0) {
            \App\Services\Catalog\CatalogCacheVersion::bump();
        }

        return self::SUCCESS;
    }

    /**
     * Extrai as chaves (dir entre games/ e /<type>) dos manifests locais do tipo.
     *
     * IMPORTANTE: só inclui manifests COMPLETOS. Um manifest truncado (chunk cortado
     * no meio — file_size << install.nsp_size, ex.: source interrompido) NÃO deve marcar
     * "convertido", senão o app oferece um install que falha (faltam NCAs do fim). Quando
     * o install.json local traz nsp_size, exigimos file_size >= 99% dele; sem esse dado,
     * não dá pra julgar e mantemos o comportamento antigo (inclui).
     *
     * @return array<int,string>
     */
    private function keysFromManifests(string $type): array
    {
        $paths = glob(storage_path("app/v3/games/*/{$type}/manifest.json"), GLOB_NOSORT) ?: [];
        $keys = [];
        foreach ($paths as $p) {
            if (!preg_match('#/games/([^/]+)/' . preg_quote($type, '#') . '/manifest\.json$#', $p, $m)) {
                continue;
            }
            if (!$this->isCompleteLocalManifest($p)) {
                continue;
            }
            $keys[$m[1]] = true;
        }
        return array_keys($keys);
    }

    /**
     * True se o manifest local não estiver truncado. Compara manifest.file_size (bytes
     * já chunkados) com install.nsp_size (tamanho real do NSP). Se não der pra medir
     * (JSON ilegível ou nsp_size ausente/0), retorna true (conservador — não bloqueia).
     */
    private function isCompleteLocalManifest(string $manifestPath): bool
    {
        $man = json_decode((string) @file_get_contents($manifestPath), true);
        $fileSize = (int) ($man['file_size'] ?? 0);
        if ($fileSize <= 0) {
            return true; // sem tamanho no manifest — não julga
        }

        $installPath = dirname($manifestPath) . '/install.json';
        $ins = json_decode((string) @file_get_contents($installPath), true);
        $nspSize = (int) ($ins['nsp_size'] ?? 0);
        if ($nspSize <= 0) {
            return true; // sem nsp_size — não julga
        }

        return $fileSize >= $nspSize * 0.99;
    }

    /**
     * Marca $column = now() nas linhas cujo $keyColumn ∈ $keys (e nulo).
     * Se $prune, limpa flags órfãs — mas só quando o manifest também não existe no B2.
     * @return array{0:int,1:int} [marcados, limpos]
     */
    private function syncColumn(string $table, string $keyColumn, string $column, string $type, array $keys, bool $prune): array
    {
        $now = now();
        $marked = 0;
        foreach (array_chunk($keys, 800) as $batch) {
            $marked += DB::table($table)
                ->whereIn($keyColumn, $batch)
                ->whereNull($column)
                ->update([$column => $now]);
        }

        if (!$prune) {
            return [$marked, 0];
        }

        // Candidatos a limpeza: têm flag mas não têm manifest LOCAL.
        $flagged = DB::table($table)->whereNotNull($column)->pluck($keyColumn)->all();
        $set = array_flip($keys);
        $candidates = array_values(array_filter($flagged, fn ($k) => !isset($set[$k])));

        // Antes de limpar, confirma no B2 (fonte autoritativa): só limpa o que sumiu de VERDADE.
        $b2 = Storage::disk('b2');
        $confirmedStale = [];
        foreach ($candidates as $key) {
            try {
                if (!$b2->exists("games/{$key}/{$type}/manifest.json")) {
                    $confirmedStale[] = $key;
                }
            } catch (\Throwable $e) {
                // Erro de checagem no B2 = não limpa (conservador). Evita reversão por falha transitória.
                Log::warning('sync-chunked-flag b2 check failed', ['key' => $key, 'type' => $type, 'error' => $e->getMessage()]);
            }
        }

        $cleared = 0;
        foreach (array_chunk($confirmedStale, 800) as $batch) {
            $cleared += DB::table($table)->whereIn($keyColumn, $batch)->whereNotNull($column)->update([$column => null]);
        }

        if ($cleared > 0) {
            Log::info('sync-chunked-flag pruned stale flags', ['table' => $table, 'column' => $column, 'type' => $type, 'cleared' => $cleared]);
        }

        return [$marked, $cleared];
    }
}
