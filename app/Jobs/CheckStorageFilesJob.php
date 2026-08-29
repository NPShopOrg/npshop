<?php

namespace App\Jobs;

use App\Services\Storage\Dto\StorageFile;
use App\Services\Storage\FileExistenceService;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CheckStorageFilesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;
    public int $tries   = 3;

    /** Backoff progressivo */
    public function backoff(): array
    {
        return [10, 60, 180];
    }

    public function __construct(
        public int $fileId
    ) {}

    public function handle(
        FileExistenceService $checker,
        GoogleDriveProvider $google,
        OneDriveProvider $onedrive
    ): void {

        /** ----------------------------------------------------------------
         * Lock por arquivo (evita dois workers processarem o mesmo ID)
         * ---------------------------------------------------------------- */
        $lock = Cache::lock("storage-check-file-{$this->fileId}", 300);

        if (!$lock->get()) {
            return; // já está sendo processado
        }

        try {

            /** ------------------------------------------------------------
             * Carrega somente o necessário (evita N+1 pesado)
             * ------------------------------------------------------------ */
            $file = StorageFile::with('user:id')
                ->where('id', $this->fileId)
                ->where('status', 'active')
                ->first();

            if (!$file) {
                return;
            }

            /** ------------------------------------------------------------
             * Resolve provider
             * ------------------------------------------------------------ */
            $provider = match ($file->provider) {
                'google'   => $google,
                'onedrive' => $onedrive,
                default    => null,
            };

            if (!$provider) {
                return;
            }

            /** ------------------------------------------------------------
             * Rate limit global (protege API externa)
             *  -> máximo 30 verificações / segundo global
             * ------------------------------------------------------------ */
            if (!Cache::add('storage-check-rate', 1, 1)) {
                $this->release(2);
                return;
            }

            /** ------------------------------------------------------------
             * Verificação real
             * ------------------------------------------------------------ */
            $exists = $checker->exists(
                $provider,
                $file->user,
                $file->provider_file_id
            );

            /** ------------------------------------------------------------
             * Atualiza somente se mudou (menos write no DB)
             * ------------------------------------------------------------ */
            if (!$exists && $file->status !== 'missing') {
                $file->update(['status' => 'missing']);
            }

        } catch (Throwable $e) {

            /** Retry automático controlado */
            $this->release(30);

        } finally {
            optional($lock)->release();
        }
    }
}
