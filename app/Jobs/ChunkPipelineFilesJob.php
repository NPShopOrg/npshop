<?php

namespace App\Jobs;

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
 * Auto-chunk v3 para uploads do NPShopPipeline. Espelha ChunkTorrentFilesJob,
 * mas desacoplado de Torrent: para cada NSP que o pipeline enviou ao B2
 * (>= 64 MiB), roda `npshop:chunk-game-v3 --source-url --upload`, gerando
 * chunks + manifest.json + install.json. Mantém o NSP inteiro (fallback legado)
 * intacto — a cripto/keys ficam sempre no servidor.
 *
 * Sequencial (um arquivo por vez) para não competir banda. Idempotente: pula
 * arquivos que já têm manifest no bucket.
 */
class ChunkPipelineFilesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 10800; // 3h: chunking faz stream do CDN, pode ser grande
    public int $tries = 1;

    private const MIN_CHUNK_SIZE = 67108864; // 64 MiB

    /**
     * @param list<array{type:string,base_titleid:string,program_id:string,b2_path:string,size_bytes:int}> $files
     */
    public function __construct(public array $files, public string $requestedBy = 'NPShopPipeline')
    {
    }

    public function middleware(): array
    {
        // Uma execução de chunk do pipeline por vez, para não competir banda com
        // o chunk dos torrents nem consigo mesmo.
        return [
            (new WithoutOverlapping('chunk-pipeline'))->expireAfter($this->timeout + 300),
        ];
    }

    public function handle(): void
    {
        $cdnBase = nps_cdn_base_url() . '/';

        $candidates = array_values(array_filter(
            $this->files,
            fn ($f) => (int) ($f['size_bytes'] ?? 0) >= self::MIN_CHUNK_SIZE
        ));

        if ($candidates === []) {
            Log::info('ChunkPipelineFilesJob: nenhum arquivo elegível (>= 64 MiB).', [
                'requested_by' => $this->requestedBy,
                'received' => count($this->files),
            ]);
            return;
        }

        $total = count($candidates);
        $done = 0;
        $failed = 0;
        Log::info('ChunkPipelineFilesJob: iniciando', compact('total') + ['requested_by' => $this->requestedBy]);

        foreach ($candidates as $file) {
            $type = strtolower(trim((string) ($file['type'] ?? '')));
            $baseTitleId = strtoupper(trim((string) ($file['base_titleid'] ?? '')));
            $programId = strtoupper(trim((string) ($file['program_id'] ?? '')));
            $b2Path = ltrim((string) ($file['b2_path'] ?? ''), '/');

            if (!in_array($type, ['base', 'update', 'dlc'], true) || $b2Path === '') {
                $failed++;
                continue;
            }

            // titleid passado ao comando + chave do manifest (idempotência) seguem
            // exatamente a convenção do npshop:chunk-*-v3 / ChunkTorrentFilesJob.
            [$titleId, $manifestKey] = match ($type) {
                'base'   => [$baseTitleId, "games/{$baseTitleId}/base/manifest.json"],
                'update' => [$baseTitleId, "games/{$baseTitleId}/update/manifest.json"],
                'dlc'    => [$programId, "games/{$programId}/dlc/manifest.json"],
            };

            if ($titleId === '') {
                $failed++;
                continue;
            }

            // Idempotência: pula se já tem manifest (ex.: re-scan / retry).
            if ($this->manifestExists($manifestKey)) {
                $done++;
                continue;
            }

            try {
                $exit = Artisan::call('npshop:chunk-game-v3', [
                    'nsp'            => sprintf('%s %s', $titleId, $type),
                    '--source-url'   => $cdnBase . $b2Path,
                    '--titleid'      => $titleId,
                    '--content-type' => $type,
                    '--upload'       => true,
                ]);

                if ($exit === 0) {
                    $done++;
                } else {
                    $failed++;
                    Log::warning('ChunkPipelineFilesJob: chunk-game-v3 falhou', [
                        'titleid' => $titleId,
                        'type'    => $type,
                        'exit'    => $exit,
                    ]);
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error('ChunkPipelineFilesJob: exceção no chunk', [
                    'titleid' => $titleId,
                    'type'    => $type,
                    'error'   => $e->getMessage(),
                ]);
            }
        }

        Log::info('ChunkPipelineFilesJob: concluído', compact('total', 'done', 'failed'));
    }

    private function manifestExists(string $key): bool
    {
        try {
            return Storage::disk('b2')->exists($key);
        } catch (\Throwable) {
            return false;
        }
    }
}
