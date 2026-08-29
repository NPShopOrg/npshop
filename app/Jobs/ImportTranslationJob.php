<?php

namespace App\Jobs;

use App\Models\Translation;
use App\Services\TranslationImportService;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ImportTranslationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 1200; // 🔥 importante pra arquivos grandes

    public function __construct(
        public string $fileName,
        public string $remotePath,
        public int $ownerUserId = 4809
    )
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $service = app(TranslationImportService::class);
        $b2 = app(B2StorageProvider::class);
        $lockKey = 'translation_import_job_' . md5(strtolower(trim($this->remotePath)));

        Cache::lock($lockKey, 900)->block(5, function () use ($service, $b2) {
            if (Translation::where('metadata->source_archive_name', $this->fileName)->exists()) {
                return;
            }

            $tmpDir = storage_path('app/tmp');
            if (!is_dir($tmpDir)) {
                @mkdir($tmpDir, 0775, true);
            }

            $localPath = $tmpDir . '/' . Str::uuid() . '.zip';

            try {
                $this->downloadToFile($b2, $localPath);

                if (!file_exists($localPath) || filesize($localPath) === 0) {
                    throw new \RuntimeException('Download inválido');
                }

                $result = $service->importFromLocalFile($localPath, $this->fileName);

                if (!($result['ok'] ?? false)) {
                    Log::warning('translation invalid', [
                        'file' => $this->fileName,
                        'error' => $result['error'],
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error('translation job failed', [
                    'file' => $this->fileName,
                    'remote' => $this->remotePath,
                    'owner_user_id' => $this->ownerUserId,
                    'error' => $e->getMessage(),
                ]);

                throw $e;
            } finally {
                if (file_exists($localPath)) {
                    @unlink($localPath);
                }
            }
        });
    }

    /**
     * 🔥 Download streaming seguro (sem estourar memória)
     */
    private function downloadToFile(B2StorageProvider $b2, string $localPath): void
    {
        try {
            $url = $b2->temporaryDownloadUrl($this->remotePath, 3600);

            if (!$url) {
                throw new \RuntimeException('Falha ao gerar URL do B2');
            }

            $fp = fopen($localPath, 'wb');

            if (!$fp) {
                throw new \RuntimeException('Falha ao abrir arquivo local');
            }

            try {
                $ch = curl_init($url);

                curl_setopt_array($ch, [
                    CURLOPT_FILE => $fp,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_TIMEOUT => 0, // 🔥 importante (sem limite)
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_FAILONERROR => true,
                    CURLOPT_USERAGENT => 'NPShop/TranslationImporter',
                ]);

                curl_exec($ch);

                if (curl_errno($ch)) {
                    throw new \RuntimeException('cURL error: ' . curl_error($ch));
                }

                $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

                if ($status >= 400) {
                    throw new \RuntimeException("HTTP {$status} ao baixar arquivo");
                }

                curl_close($ch);

            } finally {
                fclose($fp);
            }
        } catch (\Throwable $e) {
            Log::error('translation job failed', [
                'file' => $this->fileName,
                'remote' => $this->remotePath,
                'owner_user_id' => $this->ownerUserId,
                'error' => $e->getMessage(),
                'trace' => substr($e->getTraceAsString(), 0, 1000),
            ]);

            throw $e; // 🔥 importante pra retry
        }
    }
}
