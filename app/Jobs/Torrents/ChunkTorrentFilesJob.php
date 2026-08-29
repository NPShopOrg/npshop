<?php

namespace App\Jobs\Torrents;

use App\Models\Torrent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Publicação v3: para cada NSP preparado localmente,
 * roda `npshop:chunk-game-v3 --source-url --upload`, gerando chunks + manifest +
 * install.json. Mantém o NSP inteiro (fallback legado) intacto.
 *
 * Sequencial (um arquivo por vez) para não competir banda e para reportar
 * progresso de forma determinística em torrents.chunk_status.
 */
class ChunkTorrentFilesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 10800; // 3h: chunking faz stream do CDN, pode ser grande
    // Retry seguro: cada arquivo é idempotente (pula se o manifest já existe), então
    // uma re-execução só re-tenta os que faltaram. Antes tries=1 = uma falha transitória
    // (OOM/rede) matava o job sem retry.
    public int $tries = 3;

    /**
     * @param list<array{type:string,base_titleid:string,program_id:string,b2_path:string,size_bytes:int}> $files
     */
    public function __construct(public int $torrentId, public array $files, public ?string $cleanupPath = null)
    {
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('chunk-torrent-' . $this->torrentId))->expireAfter($this->timeout + 300),
        ];
    }

    public function handle(): void
    {
        $torrent = Torrent::find($this->torrentId);
        if (!$torrent) {
            return;
        }

        // Sem NSP de fallback, até arquivos pequenos precisam ser publicados em v3.
        $candidates = array_values($this->files);

        if ($candidates === []) {
            $this->writeStatus($torrent, 'skipped', 0, 0, 0, null);
            return;
        }

        $total = count($candidates);
        $done = 0;
        $failed = 0;
        $published = [];
        $this->writeStatus($torrent, 'running', $total, 0, 0, null);

        foreach ($candidates as $file) {
            $type = (string) ($file['type'] ?? '');
            $baseTitleId = strtoupper(trim((string) ($file['base_titleid'] ?? '')));
            $programId = strtoupper(trim((string) ($file['program_id'] ?? '')));
            $sourcePath = (string) ($file['source_path'] ?? '');
            $manifestKey = ltrim((string) ($file['manifest_key'] ?? ''), '/');

            if (!in_array($type, ['base', 'update', 'dlc'], true) || $sourcePath === '' || !is_file($sourcePath) || $manifestKey === '') {
                $failed++;
                $this->writeStatus($torrent, 'running', $total, $done, $failed, basename($sourcePath));
                continue;
            }

            // titleid passado ao comando + chave do manifest (idempotência) seguem
            // exatamente a convenção do npshop:chunk-all-v3.
            [$titleId, $installKey] = match ($type) {
                'base'   => [$baseTitleId, "games/{$baseTitleId}/base/install.json"],
                'update' => [$baseTitleId, "games/{$baseTitleId}/update/install.json"],
                'dlc'    => [$programId, "games/{$programId}/dlc/install.json"],
            };

            if ($titleId === '') {
                $failed++;
                $this->writeStatus($torrent, 'running', $total, $done, $failed, basename($sourcePath));
                continue;
            }

            $this->writeStatus($torrent, 'running', $total, $done, $failed, basename($sourcePath));

            // Idempotência: só pula quando os dois artefatos obrigatórios existem.
            if ($this->manifestExists($manifestKey) && $this->manifestExists($installKey)) {
                $done++;
                $published[] = [
                    'type' => $type,
                    'base_titleid' => $baseTitleId,
                    'program_id' => $programId,
                    'version_int' => (int) ($file['version_int'] ?? 0),
                    'b2_path' => $manifestKey,
                    'filename' => 'install.json',
                    'size_bytes' => (int) ($file['size_bytes'] ?? 0),
                ];
                $this->writeStatus($torrent, 'running', $total, $done, $failed, basename($sourcePath));
                continue;
            }

            try {
                $exit = Artisan::call('npshop:chunk-game-v3', [
                    'nsp'            => $sourcePath,
                    '--titleid'      => $titleId,
                    '--content-type' => $type,
                    '--upload'       => true,
                ]);

                // Só conta 'done' se o comando terminou 0 E o manifest realmente subiu ao B2.
                // Exit 0 sem manifest = upload não completou -> conta como falha (não mente 'done').
                if ($exit === 0 && $this->manifestExists($manifestKey) && $this->manifestExists($installKey)) {
                    $done++;
                    $published[] = [
                        'type' => $type,
                        'base_titleid' => $baseTitleId,
                        'program_id' => $programId,
                        'version_int' => (int) ($file['version_int'] ?? 0),
                        'b2_path' => $manifestKey,
                        'filename' => 'install.json',
                        'size_bytes' => (int) ($file['size_bytes'] ?? 0),
                    ];
                } else {
                    $failed++;
                    Log::warning('ChunkTorrentFilesJob: chunk-game-v3 falhou', [
                        'torrent_id'      => $this->torrentId,
                        'titleid'         => $titleId,
                        'type'            => $type,
                        'exit'            => $exit,
                        'manifest_subiu'  => $exit === 0 ? $this->manifestExists($manifestKey) : false,
                        'install_subiu'   => $exit === 0 ? $this->manifestExists($installKey) : false,
                    ]);
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error('ChunkTorrentFilesJob: exceção no chunk', [
                    'torrent_id' => $this->torrentId,
                    'titleid'    => $titleId,
                    'error'      => $e->getMessage(),
                ]);
            }

            $this->writeStatus($torrent, 'running', $total, $done, $failed, basename($sourcePath));
        }

        $state = $failed === 0 ? 'done' : ($done > 0 ? 'partial' : 'failed');
        $this->writeStatus($torrent, $state, $total, $done, $failed, null);

        if ($failed > 0) {
            throw new \RuntimeException("{$failed} arquivo(s) não tiveram manifest.json + install.json publicados.");
        }

        (new TorrentCompletedJob($this->torrentId))->finalizeChunkedPublication($torrent, $published);

        // Limpeza pós chunk+envio: o chunk streama do B2 (não usa mais os
        // arquivos locais), então apaga o download do qbit agora — aqui é o
        // ponto real "pós chunk e envio". Evita acúmulo em /home/qbittorrent.
        $this->cleanupQbitDownload($torrent);
        $this->safeDeletePath($this->cleanupPath);
    }

    /**
     * Falha terminal (esgotou $tries ou exceção de topo). Sem isto, um job morto
     * deixava chunk_status preso em 'running' para sempre. Marca a fase como erro
     * pra ficar visível/reprocessável no painel.
     */
    public function failed(\Throwable $e): void
    {
        $torrent = Torrent::find($this->torrentId);
        if (!$torrent) {
            return;
        }

        $prev = (array) ($torrent->chunk_status ?? []);
        $total = (int) ($prev['total'] ?? count($this->files));
        $done  = (int) ($prev['done'] ?? 0);
        $failed = max(1, (int) ($prev['failed'] ?? 0));
        // Se já chunkou alguns, é 'partial'; senão 'failed'.
        $state = $done > 0 ? 'partial' : 'failed';
        $this->writeStatus($torrent, $state, $total, $done, $failed, null);
        $torrent->update([
            'status' => Torrent::STATUS_FAILED,
            'error' => 'Publicação v3 incompleta: faltam chunks, manifest.json ou install.json.',
        ]);

        Log::error('ChunkTorrentFilesJob falha terminal', [
            'torrent_id' => $this->torrentId,
            'done'       => $done,
            'total'      => $total,
            'error'      => $e->getMessage(),
        ]);
    }

    /**
     * Apaga o torrent + arquivos do qbit após a chunkagem. Idempotente (se já
     * foi removido, é no-op). Respeita keep_seeding (quem quer semear mantém).
     */
    private function cleanupQbitDownload(Torrent $torrent): void
    {
        if (empty($torrent->hash) || (bool) config('services.torrent.keep_seeding', false)) {
            return;
        }
        try {
            app(\App\Services\Torrent\QbitClient::class)->delete((string) $torrent->hash, true);
            Log::info('ChunkTorrentFilesJob: qbit limpo pós-chunk', [
                'torrent_id' => $torrent->id, 'hash' => $torrent->hash,
            ]);
        } catch (\Throwable $e) {
            Log::warning('ChunkTorrentFilesJob: falha ao limpar qbit pós-chunk', [
                'torrent_id' => $torrent->id, 'error' => $e->getMessage(),
            ]);
        }
    }

    private function manifestExists(string $key): bool
    {
        try {
            return Storage::disk('b2')->exists($key);
        } catch (\Throwable) {
            return false;
        }
    }

    private function safeDeletePath(?string $path): void
    {
        if (!$path || !file_exists($path)) return;
        if (is_dir($path) && !is_link($path)) {
            foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
                $this->safeDeletePath($path . DIRECTORY_SEPARATOR . $entry);
            }
            @rmdir($path);
            return;
        }
        @unlink($path);
    }

    private function writeStatus(Torrent $torrent, string $state, int $total, int $done, int $failed, ?string $current): void
    {
        $torrent->forceFill([
            'chunk_status' => [
                'state'      => $state,
                'total'      => $total,
                'done'       => $done,
                'failed'     => $failed,
                'current'    => $current,
                'updated_at' => now()->toIso8601String(),
            ],
        ])->save();

        // Espelha na fase 'chunk' do pipeline (painel por fases).
        $phaseState = match ($state) {
            'done'    => Torrent::PHASE_OK,
            'partial' => Torrent::PHASE_PARTIAL,
            'failed'  => Torrent::PHASE_ERROR,
            'skipped' => Torrent::PHASE_SKIPPED,
            default   => Torrent::PHASE_RUNNING, // queued|running
        };
        $progress = $total > 0 ? ($done / $total) * 100 : ($phaseState === Torrent::PHASE_OK ? 100.0 : 0.0);
        $msg = $failed > 0 ? "{$failed} de {$total} falharam" : ($current ? "chunkando {$current}" : null);
        $torrent->update(['upload_progress' => max(0.0, min(1.0, $progress / 100.0))]);
        $torrent->setPhase(Torrent::PHASE_CHUNK, $phaseState, $progress, $msg);
        $uploadState = match ($state) {
            'done' => Torrent::PHASE_OK,
            'partial' => Torrent::PHASE_PARTIAL,
            'failed' => Torrent::PHASE_ERROR,
            default => Torrent::PHASE_RUNNING,
        };
        $uploadProgress = $total > 0 ? $progress : 0.0;
        $torrent->setPhase(Torrent::PHASE_UPLOAD, $uploadState, $uploadProgress, $msg ?: 'Publicando chunks + manifest + install.json');
    }
}
