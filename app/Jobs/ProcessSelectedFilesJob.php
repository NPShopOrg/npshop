<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\GameFileHandler;

class ProcessSelectedFilesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, Concerns\JobProgress;

    public $jobId;
    public $userId;
    public $fileIds = [];

    public $timeout = 3600;
    public $tries = 3;

    public function __construct(string $jobId, int $userId, array $fileIds)
    {
        $this->jobId = $jobId;
        $this->userId = $userId;
        $this->fileIds = array_values(array_filter($fileIds, static fn ($id) => filled($id)));
    }

    public function handle()
    {
        $fileIds = is_array($this->fileIds)
            ? array_values(array_filter($this->fileIds, static fn ($id) => filled($id)))
            : [];

        if ($fileIds === []) {
            throw new \RuntimeException('No file IDs provided to ProcessSelectedFilesJob');
        }

        $total = count($fileIds);

        $this->initProgress($this->jobId, $total, 'running');

        $this->updateProgress($this->jobId, [
            'processed' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => 'Inicializando...',
        ]);

        try {
            /** @var GoogleDriveProvider $provider */
            $provider = app(GoogleDriveProvider::class);

            /** @var GameFileHandler $handler */
            $handler = app(GameFileHandler::class);

            /** @var User|null $user */
            $user = User::find($this->userId);
            if (!$user) {
                throw new \RuntimeException('User not found');
            }

            if (!$provider->ensureBearer($user)) {
                throw new \RuntimeException('Invalid Google token');
            }

            $idx = 0;
            $ok = 0;
            $err = 0;
            $lastUpdate = microtime(true);

            foreach ($fileIds as $i => $fileId) {

                if ($this->isJobCanceled($this->jobId)) {
                    Log::info("Job {$this->jobId} canceled");
                    return;
                }

                $fileName = $fileId;

                try {
                    // 🔥 Metadata vem como StorageFile
                    $storageFile = $provider->getFileMeta($user, $fileId);

                    if (!$storageFile) {
                        throw new \RuntimeException('metadata_not_found');
                    }

                    $fileName = $storageFile->name ?? $fileId;

                    $this->updateProgress($this->jobId, [
                        'current' => "Processando: {$fileName}",
                    ]);

                    // 🔥 HANDLER (seu código já robusto)
                    $handler->processFile(
                        $provider,
                        $user,
                        $storageFile,
                        'google',
                        null,
                        false
                    );

                    $ok++;

                } catch (\Throwable $e) {

                    $err++;

                    Log::warning("ProcessSelectedFilesJob error", [
                        'file_id' => $fileId,
                        'error' => $e->getMessage(),
                    ]);

                    // 🔥 backoff leve pra Google API
                    if (
                        str_contains($e->getMessage(), 'rateLimit') ||
                        str_contains($e->getMessage(), 'backendError') ||
                        str_contains($e->getMessage(), 'quota')
                    ) {
                        usleep(500000); // 0.5s
                    }
                }

                $idx = $i + 1;

                // 🔥 throttle (mantido igual ao seu padrão)
                if ($idx % 5 === 0 || (microtime(true) - $lastUpdate) > 0.8) {

                    $cont = $this->updateProgress($this->jobId, [
                        'processed' => $idx,
                        'ok' => $ok,
                        'err' => $err,
                        'current' => $fileName,
                    ]);

                    if (!$cont) return;

                    $lastUpdate = microtime(true);
                }
            }

            $this->finishProgress($this->jobId, [
                'processed' => $idx,
                'ok' => $ok,
                'err' => $err,
                'current' => 'Processamento concluído.',
            ]);

        } catch (\Throwable $e) {
            $this->failed($e);
        }
    }

    public function failed(\Throwable $e)
    {
        Log::error("ProcessSelectedFilesJob FAILED", [
            'job_id' => $this->jobId,
            'error' => $e->getMessage(),
        ]);

        $this->failProgress($this->jobId, $e);
    }
}
