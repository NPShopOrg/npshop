<?php

namespace App\Services\Torrent;

use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameTorrent;
use App\Models\GameTorrentFile;
use App\Models\GameUpdate;
use App\Services\Catalog\CatalogCacheVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Publica no catálogo o conteúdo de um torrent já importado.
 *
 * O `GameTorrentImporter` mapeia o que existe DENTRO do torrent. Este serviço faz
 * o outro lado: cria/religa as linhas de catálogo (Game, GameUpdate, GameDlc) que
 * o console consulta, uma por arquivo instalável.
 *
 * É isso que permite baixar SÓ o update de quem já tem a base: o ticket resolve o
 * torrent por `title_id` (ver GameController::attachTorrentToTicket), e o title-ID
 * do update só existe para o cliente se houver uma linha GameUpdate com aquele
 * `program_id`. Sem esta etapa, o torrent existe mas só a base é alcançável —
 * exatamente como se o NSP estivesse guardado por nós, mas sem guardar nada.
 *
 * Não rebaixa nada: título curado à mão não é sobrescrito, e update/DLC de versão
 * menor não substitui uma versão maior já registrada.
 */
class TorrentCatalogPublisher
{
    /**
     * `b2` é legado de nomenclatura, não de armazenamento: as consultas da loja
     * filtram por `StorageProviderCatalog::premium()`, que hoje é exatamente
     * ['b2']. Um valor novo aqui sumiria com o jogo da listagem. O download nunca
     * passa por B2 — o ticket desvia para o torrent antes de qualquer lógica de
     * provider.
     */
    private const CATALOG_PROVIDER = 'b2';

    public function __construct(
        private readonly GameArtworkFetcher $artwork,
    ) {
    }

    /**
     * @return array{games:int, updates:int, dlcs:int, artwork:int, skipped:int,
     *               titles:array<int,array{title_id:string,kind:string,action:string,name:?string}>}
     */
    public function publish(GameTorrent $torrent, ?int $userId = null): array
    {
        $report = ['games' => 0, 'updates' => 0, 'dlcs' => 0, 'artwork' => 0, 'skipped' => 0, 'titles' => []];

        $files = $torrent->files()->where('is_active', true)->orderBy('file_index')->get();

        // Base primeiro: update e DLC penduram em `base_title_id`, e ter o Game já
        // criado deixa o vínculo correto de saída em vez de depender de reprocesso.
        $ordered = $files->sortBy(fn (GameTorrentFile $f) => $f->kind === 'base' ? 0 : 1)->values();

        foreach ($ordered as $file) {
            $selfTid = $this->normalizeTid($file->title_id);
            $baseTid = $this->normalizeTid($file->base_title_id) ?? $selfTid;

            if ($selfTid === null || $baseTid === null) {
                $report['skipped']++;
                continue;
            }

            $entry = match ($file->kind) {
                'base' => $this->upsertGame($selfTid, $file, $torrent, $userId),
                'update' => $this->upsertUpdate($selfTid, $baseTid, $file, $torrent, $userId),
                'dlc' => $this->upsertDlc($selfTid, $baseTid, $file, $torrent, $userId),
                default => null,
            };

            if ($entry === null) {
                $report['skipped']++;
                continue;
            }

            $report[$entry['bucket']]++;
            $report['titles'][] = [
                'title_id' => $selfTid,
                'kind' => $file->kind,
                'action' => $entry['action'],
                'name' => $entry['name'] ?? null,
            ];

            // O vínculo é sempre com o Game BASE — é ele que o app usa para
            // agrupar update e DLC sob o mesmo card.
            $gameId = $this->gameIdFor($baseTid);
            if ($gameId !== null && (int) $file->game_id !== $gameId) {
                $file->game_id = $gameId;
                $file->save();
            }
        }

        // Arte só do que é base: update e DLC aparecem sob o card da base.
        foreach ($files->where('kind', 'base') as $file) {
            $tid = $this->normalizeTid($file->title_id);
            if ($tid === null) {
                continue;
            }
            $got = $this->artwork->ensureArtwork($tid);
            if ($got['icon'] || $got['banner']) {
                $report['artwork']++;
            }
        }

        // Sem isto o jogo novo só aparece quando o cache do catálogo expira.
        CatalogCacheVersion::bump();

        return $report;
    }

    /** @return array{bucket:string, action:string, name:?string} */
    private function upsertGame(string $tid, GameTorrentFile $file, GameTorrent $torrent, ?int $userId): array
    {
        $game = Game::whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])->first();
        $meta = $this->artwork->metadata($tid);
        $name = $meta['name'] ?? $this->nameFromFile($file, $torrent);

        if ($game === null) {
            $game = Game::create([
                'user_id' => $userId ?? 4809,
                'titleid' => $tid,
                'title' => Str::limit($name, 250, ''),
                'console' => 'Switch',
                'storage_provider' => self::CATALOG_PROVIDER,
                'image' => "site/images/{$tid}_icon.jpg",
                'banner' => "site/images/{$tid}.jpg",
                'fileSize' => (int) $file->size_bytes,
                'filename' => basename((string) $file->path),
                'url' => 'torrent://' . $torrent->info_hash,
                'shared' => 0,
                'status' => 'active',
                'is_active' => 1,
            ]);

            return ['bucket' => 'games', 'action' => 'criado', 'name' => $game->title];
        }

        // Já existia: religa e aponta para o torrent, mas NÃO troca o título —
        // pode ter sido curado à mão, e o nome do release costuma ser pior.
        $game->status = 'active';
        $game->is_active = 1;
        $game->storage_provider = self::CATALOG_PROVIDER;
        $game->url = 'torrent://' . $torrent->info_hash;
        $game->filename = basename((string) $file->path);
        $game->fileSize = (int) $file->size_bytes;
        if (blank($game->title) && $name !== null) {
            $game->title = Str::limit($name, 250, '');
        }
        $game->save();

        return ['bucket' => 'games', 'action' => 'religado', 'name' => $game->title];
    }

    /** @return array{bucket:string, action:string, name:?string}|null */
    private function upsertUpdate(
        string $tid,
        string $baseTid,
        GameTorrentFile $file,
        GameTorrent $torrent,
        ?int $userId
    ): ?array {
        $version = (int) ($file->version ?? 0);

        $row = GameUpdate::whereRaw('UPPER(TRIM(program_id)) = ?', [$tid])->first();

        if ($row !== null && (int) $row->version_int > $version) {
            // Versão registrada é mais nova: não rebaixa.
            return ['bucket' => 'updates', 'action' => 'mantido (v' . $row->version_int . ')', 'name' => null];
        }

        $payload = [
            'user_id' => $userId ?? 4809,
            'base_title_id' => $baseTid,
            'program_id' => $tid,
            'version_int' => $version,
            'version' => (string) $version,
            'size_bytes' => (int) $file->size_bytes,
            'fileSize' => (int) $file->size_bytes,
            'storage_provider' => self::CATALOG_PROVIDER,
            'url' => 'torrent://' . $torrent->info_hash,
            'filename' => basename((string) $file->path),
        ];

        if ($row === null) {
            GameUpdate::create($payload);

            return ['bucket' => 'updates', 'action' => 'criado (v' . $version . ')', 'name' => null];
        }

        $row->fill($payload)->save();

        return ['bucket' => 'updates', 'action' => 'atualizado (v' . $version . ')', 'name' => null];
    }

    /** @return array{bucket:string, action:string, name:?string}|null */
    private function upsertDlc(
        string $tid,
        string $baseTid,
        GameTorrentFile $file,
        GameTorrent $torrent,
        ?int $userId
    ): ?array {
        $row = GameDlc::whereRaw('UPPER(TRIM(program_id)) = ?', [$tid])->first();

        $payload = [
            'user_id' => $userId ?? 4809,
            'base_title_id' => $baseTid,
            'program_id' => $tid,
            'name' => Str::limit($this->dlcNameFromFile($file), 250, ''),
            'size_bytes' => (int) $file->size_bytes,
            'fileSize' => (int) $file->size_bytes,
            'storage_provider' => self::CATALOG_PROVIDER,
            'url' => 'torrent://' . $torrent->info_hash,
            'filename' => basename((string) $file->path),
        ];

        if ($row === null) {
            GameDlc::create($payload);

            return ['bucket' => 'dlcs', 'action' => 'criado', 'name' => $payload['name']];
        }

        $row->fill($payload)->save();

        return ['bucket' => 'dlcs', 'action' => 'atualizado', 'name' => $payload['name']];
    }

    private function gameIdFor(string $baseTid): ?int
    {
        return Game::whereRaw('UPPER(TRIM(titleid)) = ?', [$baseTid])->value('id');
    }

    /** Nome legível a partir do arquivo, quando a fonte de metadados não conhece o ID. */
    private function nameFromFile(GameTorrentFile $file, GameTorrent $torrent): string
    {
        $base = basename((string) $file->path);
        // Tira extensão, [tid], [vN] e sobras de release.
        $name = preg_replace('/\.(nsp|nsz|xci|xcz)$/i', '', $base) ?? $base;
        $name = preg_replace('/\[[^\]]*\]/', ' ', $name) ?? $name;
        $name = preg_replace('/\([^)]*\)/', ' ', $name) ?? $name;
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);

        return $name !== '' ? $name : Str::limit($torrent->name, 250, '');
    }

    private function dlcNameFromFile(GameTorrentFile $file): string
    {
        $name = $this->nameFromFile($file, new GameTorrent(['name' => 'DLC']));

        return $name !== '' ? $name : 'DLC';
    }

    private function normalizeTid(?string $tid): ?string
    {
        $tid = strtoupper(trim((string) $tid));

        return preg_match('/^[0-9A-F]{16}$/', $tid) ? $tid : null;
    }
}
