<?php

namespace App\Console\Commands;

use App\Models\Save;
use App\Models\User;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class RelocateUserSaves extends Command
{
    protected $signature = 'saves:relocate-user
        {--user_id= : Usuario alvo}
        {--limit=0 : Limite maximo de saves}
        {--dry-run : Nao grava alteracoes}';

    protected $description = 'Realoca saves para layout por user_id (local e cloud)';

    public function handle(
        GoogleDriveProvider $googleProvider,
        OneDriveProvider $oneDriveProvider
    ): int {
        $userId = (int)$this->option('user_id');
        if ($userId <= 0) {
            $this->error('Informe --user_id');
            return self::FAILURE;
        }

        $user = User::find($userId);
        if (!$user) {
            $this->error('Usuario nao encontrado.');
            return self::FAILURE;
        }

        $limit = max(0, (int)$this->option('limit'));
        $dryRun = (bool)$this->option('dry-run');

        $query = Save::where('user_id', $userId)->orderByDesc('created_at');
        $total = (clone $query)->count();
        if ($limit > 0) {
            $total = min($total, $limit);
        }

        if ($total <= 0) {
            $this->info('Nada para migrar.');
            return self::SUCCESS;
        }

        $this->info("Iniciando relocalizacao de {$total} save(s) do usuario {$userId}...");

        $processed = 0;
        $ok = 0;
        $failed = 0;

        foreach ($query->cursor() as $save) {
            if ($limit > 0 && $processed >= $limit) {
                break;
            }
            $processed++;

            $title = strtoupper(trim((string)$save->title_id));
            if ($title === '') {
                $title = 'UNKNOWN';
            }

            $newFilename = (string)$save->id . '.zip';
            $newPath = "users/{$userId}/{$title}/{$newFilename}";

            $source = null;
            $bytes = $this->loadBytes($save, $user, $googleProvider, $oneDriveProvider, $source);
            if (!is_string($bytes) || $bytes === '') {
                $failed++;
                $this->error("[{$processed}/{$total}] {$save->id} falha em obter bytes ({$source})");
                continue;
            }

            $preferred = (string)($user->save_storage_provider ?? 'google');
            $providers = $preferred === 'onedrive' ? ['onedrive', 'google'] : ['google', 'onedrive'];
            $pathParts = ['NPShop', 'Saves', 'users', (string)$userId, $title, (string)$save->id];

            $uploadedProvider = null;
            $uploadedId = null;
            $uploadedPath = null;

            foreach ($providers as $provider) {
                try {
                    if ($provider === 'google' && !empty($user->google_token)) {
                        $gctl = app(\App\Http\Controllers\GoogleDriveController::class);
                        $res = $gctl->driveUploadBytesForUser($user->id, $bytes, $newFilename, (string)($save->content_type ?: 'application/zip'), $pathParts);
                        if (!empty($res['id'])) {
                            $uploadedProvider = 'google';
                            $uploadedId = (string)$res['id'];
                            $uploadedPath = implode('/', [...$pathParts, $newFilename]);
                            break;
                        }
                    }

                    if ($provider === 'onedrive' && !empty($user->onedrive_token)) {
                        $ctl = app(\App\Http\Controllers\OneDriveController::class);
                        $res = $ctl->onedriveUploadBytesForUser($user->id, $bytes, $newFilename, $pathParts);
                        if (!empty($res['id'])) {
                            $uploadedProvider = 'onedrive';
                            $uploadedId = (string)$res['id'];
                            $uploadedPath = (string)($res['path'] ?? implode('/', [...$pathParts, $newFilename]));
                            break;
                        }
                    }
                } catch (\Throwable $e) {
                    // tenta proximo provider
                }
            }

            if (!$dryRun) {
                try {
                    Storage::disk('saves')->put($newPath, $bytes);

                    $save->path = $newPath;
                    $save->size_bytes = (int)Storage::disk('saves')->size($newPath);
                    $save->sha256 = hash('sha256', $bytes);

                    if ($uploadedId) {
                        $save->gdrive_file_id = $uploadedId;
                        $save->gdrive_path = $uploadedPath;
                        $save->storage_provider = $uploadedProvider;
                    }

                    $save->save();
                } catch (\Throwable $e) {
                    $failed++;
                    $this->error("[{$processed}/{$total}] {$save->id} erro ao salvar: {$e->getMessage()}");
                    continue;
                }
            }

            $ok++;
            $cloudMsg = $uploadedId ? ("cloud={$uploadedProvider}") : 'cloud=mantido';
            $this->info("[{$processed}/{$total}] {$save->id} ok src={$source} {$cloudMsg}");
        }

        $this->newLine();
        $this->info('Relocalizacao finalizada.');
        $this->line("processados={$processed}");
        $this->line("ok={$ok}");
        $this->line("falhas={$failed}");

        return self::SUCCESS;
    }

    private function loadBytes(
        Save $save,
        User $user,
        GoogleDriveProvider $googleProvider,
        OneDriveProvider $oneDriveProvider,
        ?string &$source = null
    ): ?string {
        $path = ltrim((string)$save->path, '/');

        $variants = array_values(array_unique(array_filter([
            $path !== '' ? $path : null,
            str_starts_with($path, 'saves/') ? substr($path, 6) : null,
            'saves/' . $path,
        ])));

        foreach (['saves', 'local'] as $disk) {
            foreach ($variants as $variant) {
                try {
                    if (Storage::disk($disk)->exists($variant)) {
                        $source = "{$disk}:{$variant}";
                        return Storage::disk($disk)->get($variant);
                    }
                } catch (\Throwable $e) {
                    continue;
                }
            }
        }

        $fileId = trim((string)$save->gdrive_file_id);
        if ($fileId === '') {
            $source = 'missing_file_id';
            return null;
        }

        $provider = strtolower((string)($save->storage_provider ?: 'google'));
        if ($provider === 'onedrive') {
            $source = 'onedrive';
            $bytes = $this->downloadAllByRange($oneDriveProvider, $user, $fileId);
            if (is_string($bytes) && $bytes !== '') {
                return $bytes;
            }

            $source = 'onedrive_fallback_google';
            return $this->downloadAllByRange($googleProvider, $user, $fileId);
        }

        $source = 'google';
        $bytes = $this->downloadAllByRange($googleProvider, $user, $fileId);
        if (is_string($bytes) && $bytes !== '') {
            return $bytes;
        }

        $source = 'google_fallback_onedrive';
        return $this->downloadAllByRange($oneDriveProvider, $user, $fileId);
    }

    private function downloadAllByRange(object $provider, User $owner, string $fileId): ?string
    {
        try {
            $meta = $provider->getFileMeta($owner, $fileId);
            if (!$meta) return null;

            $size = (int)($meta->size ?? 0);
            if ($size <= 0) return null;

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
