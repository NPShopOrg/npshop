<?php

namespace App\Console\Commands;

use App\Models\Save;
use App\Models\User;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class RehydrateLocalSaves extends Command
{
    protected $signature = 'saves:rehydrate-local
        {--user_id= : Processa apenas saves de um usuario}
        {--limit=0 : Limite maximo de saves para processar}
        {--force : Rebaixa mesmo quando arquivo local ja existe}
        {--dry-run : Nao grava no disco local}';

    protected $description = 'Restaura copias locais (storage/saves) baixando saves que existem apenas na nuvem';

    public function handle(
        GoogleDriveProvider $googleProvider,
        OneDriveProvider $oneDriveProvider
    ): int {
        $userId = $this->option('user_id');
        $limit = max(0, (int)$this->option('limit'));
        $force = (bool)$this->option('force');
        $dryRun = (bool)$this->option('dry-run');

        $query = Save::query()
            ->whereNotNull('gdrive_file_id')
            ->where('gdrive_file_id', '!=', '')
            ->orderByDesc('created_at');

        if (!empty($userId)) {
            $query->where('user_id', (int)$userId);
        }

        $total = (clone $query)->count();
        if ($limit > 0) {
            $total = min($total, $limit);
        }

        if ($total <= 0) {
            $this->info('Nada para processar.');
            return self::SUCCESS;
        }

        $this->info("Iniciando rehydrate local de {$total} save(s)...");

        $processed = 0;
        $restored = 0;
        $already = 0;
        $missingOwner = 0;
        $missingPath = 0;
        $downloadFail = 0;
        $writeFail = 0;

        foreach ($query->cursor() as $save) {
            if ($limit > 0 && $processed >= $limit) {
                break;
            }
            $processed++;

            $path = ltrim((string)$save->path, '/');
            if ($path === '') {
                $missingPath++;
                $this->warn("[{$processed}/{$total}] {$save->id} sem path local");
                continue;
            }

            if (!$force && Storage::disk('saves')->exists($path)) {
                $already++;
                $this->line("[{$processed}/{$total}] {$save->id} ja existe local");
                continue;
            }

            $owner = User::find((int)$save->user_id);
            if (!$owner) {
                $missingOwner++;
                $this->warn("[{$processed}/{$total}] {$save->id} owner ausente");
                continue;
            }

            $source = null;
            $bytes = $this->loadBytesFromCloud($save, $owner, $googleProvider, $oneDriveProvider, $source);
            if (!is_string($bytes) || $bytes === '') {
                $downloadFail++;
                $this->error("[{$processed}/{$total}] {$save->id} falha download ({$source})");
                continue;
            }

            if ($dryRun) {
                $restored++;
                $this->line("[{$processed}/{$total}] {$save->id} dry-run ok ({$source}) -> {$path}");
                continue;
            }

            try {
                Storage::disk('saves')->put($path, $bytes);
                $written = (int)Storage::disk('saves')->size($path);
                if ($written <= 0) {
                    $writeFail++;
                    $this->error("[{$processed}/{$total}] {$save->id} escrita invalida");
                    continue;
                }

                if ((int)$save->size_bytes <= 0 || (int)$save->size_bytes !== $written) {
                    $save->size_bytes = $written;
                    $save->save();
                }

                $restored++;
                $this->info("[{$processed}/{$total}] {$save->id} restaurado ({$source})");
            } catch (\Throwable $e) {
                $writeFail++;
                $this->error("[{$processed}/{$total}] {$save->id} erro escrita: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->info('Rehydrate finalizado.');
        $this->line("processados={$processed}");
        $this->line("restaurados={$restored}");
        $this->line("ja_existiam={$already}");
        $this->line("owner_ausente={$missingOwner}");
        $this->line("sem_path={$missingPath}");
        $this->line("falha_download={$downloadFail}");
        $this->line("falha_escrita={$writeFail}");

        return self::SUCCESS;
    }

    private function loadBytesFromCloud(
        Save $save,
        User $owner,
        GoogleDriveProvider $googleProvider,
        OneDriveProvider $oneDriveProvider,
        ?string &$source = null
    ): ?string {
        $provider = strtolower((string)($save->storage_provider ?: 'google'));
        $fileId = trim((string)$save->gdrive_file_id);

        if ($fileId === '') {
            $source = 'missing_file_id';
            return null;
        }

        if ($provider === 'onedrive') {
            $source = 'onedrive';
            $bytes = $this->downloadAllByRange($oneDriveProvider, $owner, $fileId);
            if (is_string($bytes) && $bytes !== '') {
                return $bytes;
            }

            $source = 'onedrive_fallback_google';
            return $this->downloadAllByRange($googleProvider, $owner, $fileId);
        }

        $source = 'google';
        $bytes = $this->downloadAllByRange($googleProvider, $owner, $fileId);
        if (is_string($bytes) && $bytes !== '') {
            return $bytes;
        }

        $source = 'google_fallback_onedrive';
        return $this->downloadAllByRange($oneDriveProvider, $owner, $fileId);
    }

    private function downloadAllByRange(object $provider, User $owner, string $fileId): ?string
    {
        try {
            $meta = $provider->getFileMeta($owner, $fileId);
            if (!$meta) {
                return null;
            }

            $size = (int)($meta->size ?? 0);
            if ($size <= 0) {
                return null;
            }

            $chunkSize = 4 * 1024 * 1024;
            $offset = 0;
            $out = '';

            while ($offset < $size) {
                $len = min($chunkSize, $size - $offset);
                $part = $provider->downloadRange($owner, $fileId, $offset, $len);
                if (!is_string($part) || $part === '') {
                    return null;
                }
                $out .= $part;
                $offset += strlen($part);
            }

            return strlen($out) === $size ? $out : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
