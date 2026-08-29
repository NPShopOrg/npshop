<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Chunka UM jogo (base/update/dlc) pro formato v3 via STREAMING
 * (npshop:chunk-game-v3 --source-url --upload): lê o NSP fonte do CDN em
 * range reads, gera 1 chunk por vez + manifest e sobe pro B2 — nunca
 * materializa o NSP inteiro em disco.
 *
 * Idempotente: pula se o manifest já existe. É o gatilho comum de conversão
 * disparado por TODO fluxo de upload/import ao persistir um jogo em b2
 * (funil GameFileHandler::persist), pra que tudo chegue no v3 na hora.
 */
class ChunkGameV3Job implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 21600;
    public int $tries = 2;

    public function __construct(
        public string $titleId,
        public string $contentType, // base | update | dlc
        public string $b2Path,      // chave B2 do NSP fonte
        public string $manifestKey  // games/<...>/<type>/manifest.json (idempotência)
    ) {
        $this->onQueue('low');
    }

    public function handle(): void
    {
        if ($this->b2Path === '' || $this->titleId === '') {
            return;
        }
        if ($this->manifestExists($this->manifestKey)) {
            return; // já convertido
        }

        $exit = Artisan::call('npshop:chunk-game-v3', [
            'nsp'            => sprintf('%s %s', $this->titleId, $this->contentType),
            '--source-url'   => $this->cdnBase() . ltrim($this->b2Path, '/'),
            '--titleid'      => $this->titleId,
            '--content-type' => $this->contentType,
            '--upload'       => true,
        ]);

        // Exit != 0 = falha REAL. Antes só logava e o job era marcado como sucesso
        // (sem retry, sem failed_jobs) — falha silenciosa. Agora lança pra acionar
        // o retry ($tries) e, esgotado, cair em failed_jobs (visível/reprocessável).
        if ($exit !== 0) {
            throw new \RuntimeException(sprintf(
                'chunk-game-v3 falhou (exit=%d) para %s/%s',
                $exit, $this->titleId, $this->contentType
            ));
        }

        // Sucesso do comando mas manifest ausente no B2 = também é falha (upload não subiu).
        if (!$this->manifestExists($this->manifestKey)) {
            throw new \RuntimeException(sprintf(
                'chunk-game-v3 terminou 0 mas manifest %s não existe no B2 (%s/%s)',
                $this->manifestKey, $this->titleId, $this->contentType
            ));
        }

        // Aponta o url do catálogo pros chunks. Sem isto o título ingerido de um .nsz
        // fica com a extensão original no url, e o ticket rejeita provider=b2 com
        // package_format != nsp (GameController ~2643) — chunks perfeitos no CDN e
        // "invalid_package_format" no console. O url também é de onde o ticket deriva
        // o diretório dos chunks (v3ChunkPaths), então o caminho canônico resolve os dois.
        $this->pointUrlToChunks();

        // Política v3: base chunkada com sucesso -> título agora é instalável pelo homebrew.
        // Ativa se estava 'pending' (jogo gated de Drive/OneDrive/Community sem v3).
        if ($this->contentType === 'base') {
            try {
                \App\Models\Game::whereRaw('UPPER(TRIM(titleid)) = ?', [strtoupper($this->titleId)])
                    ->where('status', 'pending')
                    ->update(['status' => 'active']);
            } catch (\Throwable $e) {
                Log::warning('ChunkGameV3Job flip pending->active falhou: ' . $e->getMessage());
            }
        }
    }

    /**
     * url/filename da linha -> caminho canônico dos chunks (games/<dir>/<type>/<TID>.nsp).
     *
     * $this->titleId é o titleid do DIRETÓRIO publicado: base p/ base e update, e o
     * program id do próprio DLC p/ dlc. Em update, cada linha tem seu program_id, então
     * a url sai por linha e não pelo diretório.
     */
    private function pointUrlToChunks(): void
    {
        $dir = strtoupper($this->titleId);
        $type = $this->contentType;

        try {
            if ($type === 'base') {
                \Illuminate\Support\Facades\DB::table('games')
                    ->whereRaw('UPPER(TRIM(titleid)) = ?', [$dir])
                    ->update($this->urlColumns('games', "games/{$dir}/base/{$dir}.nsp", $dir));
                return;
            }

            if ($type === 'dlc') {
                \Illuminate\Support\Facades\DB::table('game_dlcs')
                    ->whereRaw('UPPER(TRIM(program_id)) = ?', [$dir])
                    ->update($this->urlColumns('game_dlcs', "games/{$dir}/dlc/{$dir}.nsp", $dir));
                return;
            }

            $rows = \Illuminate\Support\Facades\DB::table('game_updates')
                ->whereRaw('UPPER(TRIM(base_title_id)) = ?', [$dir])
                ->get(['id', 'program_id']);
            foreach ($rows as $r) {
                $pid = strtoupper(trim((string) $r->program_id));
                if (!preg_match('/^[0-9A-F]{16}$/', $pid)) {
                    continue;
                }
                \Illuminate\Support\Facades\DB::table('game_updates')
                    ->where('id', $r->id)
                    ->update($this->urlColumns('game_updates', "games/{$dir}/update/{$pid}.nsp", $pid));
            }
        } catch (\Throwable $e) {
            // Chunk já está publicado; url errada é degradação, não motivo pra retry.
            Log::warning('ChunkGameV3Job pointUrlToChunks falhou: ' . $e->getMessage());
        }
    }

    /** @return array<string,mixed> */
    private function urlColumns(string $table, string $url, string $tid): array
    {
        $cols = ['url' => $url, 'updated_at' => now()];
        if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'filename')) {
            $cols['filename'] = "{$tid}.nsp";
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'drive_file_id')) {
            $cols['drive_file_id'] = $url;
        }
        return $cols;
    }

    /** Falha terminal (esgotou $tries) — registra com contexto pra triagem no admin. */
    public function failed(\Throwable $e): void
    {
        Log::error('ChunkGameV3Job falha terminal', [
            'titleid'      => $this->titleId,
            'type'         => $this->contentType,
            'b2Path'       => $this->b2Path,
            'manifest_key' => $this->manifestKey,
            'error'        => $e->getMessage(),
        ]);
    }

    private function manifestExists(string $key): bool
    {
        try {
            return Storage::disk('b2')->exists($key);
        } catch (\Throwable) {
            return false;
        }
    }

    private function cdnBase(): string
    {
        return nps_cdn_base_url() . '/';
    }
}
