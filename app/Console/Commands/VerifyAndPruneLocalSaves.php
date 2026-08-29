<?php

namespace App\Console\Commands;

use App\Models\Save;
use App\Models\User;
use App\Services\SaveCloudVerificationService;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class VerifyAndPruneLocalSaves extends Command
{
    protected $signature = 'saves:verify-prune-local
        {--user_id= : Processa apenas um usuario}
        {--per-page=150 : Itens por pagina na verificacao em massa}
        {--limit-users=0 : Limite de usuarios (0 = todos)}
        {--limit-saves=0 : Limite de saves por usuario para prune (0 = todos)}
        {--skip-verify : Pula etapa de verificacao/relink em nuvem e executa apenas prune local}
        {--dry-run : Nao altera dados/remocao local}';

    protected $description = 'Verifica saves em massa no cloud e remove copias locais apenas quando o provider escolhido estiver confirmado';

    public function handle(
        SaveCloudVerificationService $verification,
        GoogleDriveProvider $google,
        OneDriveProvider $onedrive
    ): int {
        $userId = (int) $this->option('user_id');
        $perPage = max(50, min((int) $this->option('per-page'), 500));
        $limitUsers = max(0, (int) $this->option('limit-users'));
        $limitSaves = max(0, (int) $this->option('limit-saves'));
        $skipVerify = (bool) $this->option('skip-verify');
        $dryRun = (bool) $this->option('dry-run');

        $usersQuery = User::query()
            ->whereIn('id', Save::query()->select('user_id')->distinct())
            ->orderBy('id');

        if ($userId > 0) {
            $usersQuery->where('id', $userId);
        }

        $processedUsers = 0;
        $totalChecked = 0;
        $totalRelinked = 0;
        $totalMissing = 0;
        $totalErrors = 0;
        $totalDiscovered = 0;
        $totalLocalFound = 0;
        $totalLocalDeleted = 0;
        $totalLocalSkipped = 0;

        foreach ($usersQuery->cursor() as $user) {
            if ($limitUsers > 0 && $processedUsers >= $limitUsers) {
                break;
            }

            $processedUsers++;
            $preferred = $this->normalizeProvider((string) ($user->save_storage_provider ?? 'google'));
            $this->info("[User {$user->id}] provider preferido: {$preferred}");

            $userSummary = [
                'checked' => 0,
                'relinked' => 0,
                'missing' => 0,
                'errors' => 0,
                'discovered' => 0,
            ];

            if (!$skipVerify) {
                $page = 1;
                do {
                    $summary = $verification->verifyForUserPage(
                        userId: (int) $user->id,
                        page: $page,
                        perPage: $perPage,
                        onlyMissingCloud: false
                    );

                    $userSummary['checked'] += (int) ($summary['checked'] ?? 0);
                    $userSummary['relinked'] += (int) ($summary['relinked'] ?? 0);
                    $userSummary['missing'] += (int) ($summary['missing'] ?? 0);
                    $userSummary['errors'] += (int) ($summary['errors'] ?? 0);
                    $userSummary['discovered'] += (int) ($summary['discovered'] ?? 0);

                    $page++;
                    $hasMore = !empty($summary['has_more']);
                } while ($hasMore);
            }

            $prune = $this->pruneLocalForUser(
                user: $user,
                google: $google,
                onedrive: $onedrive,
                dryRun: $dryRun,
                limitSaves: $limitSaves
            );

            $totalChecked += $userSummary['checked'];
            $totalRelinked += $userSummary['relinked'];
            $totalMissing += $userSummary['missing'];
            $totalErrors += $userSummary['errors'];
            $totalDiscovered += $userSummary['discovered'];
            $totalLocalFound += $prune['local_found'];
            $totalLocalDeleted += $prune['local_deleted'];
            $totalLocalSkipped += $prune['local_skipped'];

            $this->line(
                "  verify: checked={$userSummary['checked']} relinked={$userSummary['relinked']} discovered={$userSummary['discovered']} missing={$userSummary['missing']} errors={$userSummary['errors']}"
            );
            $this->line(
                "  prune: local_found={$prune['local_found']} local_deleted={$prune['local_deleted']} local_skipped={$prune['local_skipped']}"
            );
        }

        $this->newLine();
        $this->info('Resumo geral:');
        $this->line("users={$processedUsers}");
        $this->line("checked={$totalChecked}");
        $this->line("relinked={$totalRelinked}");
        $this->line("discovered={$totalDiscovered}");
        $this->line("missing={$totalMissing}");
        $this->line("errors={$totalErrors}");
        $this->line("local_found={$totalLocalFound}");
        $this->line("local_deleted={$totalLocalDeleted}");
        $this->line("local_skipped={$totalLocalSkipped}");

        return self::SUCCESS;
    }

    private function pruneLocalForUser(
        User $user,
        GoogleDriveProvider $google,
        OneDriveProvider $onedrive,
        bool $dryRun,
        int $limitSaves
    ): array {
        $preferred = $this->normalizeProvider((string) ($user->save_storage_provider ?? 'google'));
        $processed = 0;
        $localFound = 0;
        $localDeleted = 0;
        $localSkipped = 0;

        Save::query()
            ->where('user_id', $user->id)
            ->whereNotNull('path')
            ->where('path', '!=', '')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (
                $user,
                $google,
                $onedrive,
                $preferred,
                $dryRun,
                $limitSaves,
                &$processed,
                &$localFound,
                &$localDeleted,
                &$localSkipped
            ) {
                foreach ($rows as $save) {
                    if ($limitSaves > 0 && $processed >= $limitSaves) {
                        return false;
                    }
                    $processed++;

                    $local = $this->resolveLocalCopy($save);
                    if (!$local) {
                        continue;
                    }

                    $localFound++;

                    $ensured = $this->ensureOnPreferredProvider(
                        save: $save,
                        user: $user,
                        preferred: $preferred,
                        local: $local,
                        google: $google,
                        onedrive: $onedrive,
                        dryRun: $dryRun
                    );

                    if (!$ensured) {
                        $localSkipped++;
                        continue;
                    }

                    if ($dryRun) {
                        $localDeleted++;
                        continue;
                    }

                    try {
                        $deleted = Storage::disk($local['disk'])->delete($local['path']);
                        if ($deleted) {
                            $localDeleted++;
                        } else {
                            $localSkipped++;
                            Log::warning('Local save copy was not deleted (delete returned false)', [
                                'save_id' => $save->id,
                                'disk' => $local['disk'],
                                'path' => $local['path'],
                            ]);
                        }
                    } catch (\Throwable $e) {
                        $localSkipped++;
                        Log::warning('Failed to delete local save copy', [
                            'save_id' => $save->id,
                            'disk' => $local['disk'],
                            'path' => $local['path'],
                            'err' => $e->getMessage(),
                        ]);
                    }
                }

                return true;
            });

        return [
            'local_found' => $localFound,
            'local_deleted' => $localDeleted,
            'local_skipped' => $localSkipped,
        ];
    }

    private function ensureOnPreferredProvider(
        Save $save,
        User $user,
        string $preferred,
        array $local,
        GoogleDriveProvider $google,
        OneDriveProvider $onedrive,
        bool $dryRun
    ): bool {
        $fileId = trim((string) ($save->gdrive_file_id ?? ''));
        $provider = $this->normalizeProvider((string) ($save->storage_provider ?? ''));

        if ($fileId !== '' && $provider === $preferred) {
            try {
                $exists = $preferred === 'google'
                    ? $google->fileExists($user, $fileId)
                    : $onedrive->fileExists($user, $fileId);
                if ($exists) {
                    return true;
                }
            } catch (\Throwable $e) {
                Log::warning('Preferred cloud existence check failed', [
                    'save_id' => $save->id,
                    'provider' => $preferred,
                    'err' => $e->getMessage(),
                ]);
            }
        }

        if ($dryRun) {
            return false;
        }

        $disk = (string) ($local['disk'] ?? '');
        $path = (string) ($local['path'] ?? '');
        if ($disk === '' || $path === '') {
            return false;
        }

        try {
            $bytes = Storage::disk($disk)->get($path);
        } catch (\Throwable $e) {
            Log::warning('Failed reading local save before cloud upload', [
                'save_id' => $save->id,
                'disk' => $disk,
                'path' => $path,
                'err' => $e->getMessage(),
            ]);
            return false;
        }

        if (!is_string($bytes) || $bytes === '') {
            return false;
        }

        $filename = basename($path);
        if ($filename === '' || $filename === '.' || $filename === '..') {
            $filename = (string) $save->id . '.zip';
        }

        $pathParts = $this->buildCloudPathParts($save, $user);
        $mime = trim((string) ($save->content_type ?? 'application/zip')) ?: 'application/zip';

        try {
            if ($preferred === 'google') {
                if (empty($user->google_token)) {
                    return false;
                }

                $uploaded = $google->uploadBytesForUser($user, $bytes, $filename, $mime, $pathParts);
                if (empty($uploaded['id'])) {
                    return false;
                }

                $save->gdrive_file_id = (string) $uploaded['id'];
                $save->gdrive_path = implode('/', [...$pathParts, $filename]);
                $save->storage_provider = 'google';
                if ((int) $save->size_bytes <= 0) {
                    $save->size_bytes = strlen($bytes);
                }
                $save->save();
                return true;
            }

            if (empty($user->onedrive_token)) {
                return false;
            }

            $uploaded = $onedrive->uploadBytesForUser($user, $bytes, $filename, $pathParts);
            if (empty($uploaded['id'])) {
                return false;
            }

            $save->gdrive_file_id = (string) $uploaded['id'];
            $save->gdrive_path = (string) ($uploaded['path'] ?? implode('/', [...$pathParts, $filename]));
            $save->storage_provider = 'onedrive';
            if ((int) $save->size_bytes <= 0) {
                $save->size_bytes = strlen($bytes);
            }
            $save->save();
            return true;
        } catch (\Throwable $e) {
            Log::warning('Failed uploading save to preferred provider', [
                'save_id' => $save->id,
                'user_id' => $user->id,
                'preferred' => $preferred,
                'err' => $e->getMessage(),
            ]);
            return false;
        }
    }

    private function buildCloudPathParts(Save $save, User $user): array
    {
        $rawPath = ltrim(str_replace('\\', '/', trim((string) $save->path)), '/');
        $title = strtoupper(trim((string) $save->title_id));
        if ($title === '') {
            $title = 'UNKNOWN';
        }

        $timestamp = '';
        if (preg_match('#^users/\d+/[A-Za-z0-9_\-]+/([^/]+)/#', $rawPath, $m)) {
            $timestamp = (string) ($m[1] ?? '');
        }
        if ($timestamp === '') {
            $timestamp = optional($save->created_at)->format('Ymd_His') ?: now()->format('Ymd_His');
        }

        return ['NPShop', 'Saves', 'users', (string) $user->id, $title, $timestamp];
    }

    private function resolveLocalCopy(Save $save): ?array
    {
        $rawPath = ltrim(str_replace('\\', '/', trim((string) $save->path)), '/');

        $variants = array_values(array_unique(array_filter([
            $rawPath !== '' ? $rawPath : null,
            str_starts_with($rawPath, 'saves/') ? substr($rawPath, 6) : null,
            str_starts_with($rawPath, 'app/') ? substr($rawPath, 4) : null,
            str_starts_with($rawPath, 'public/') ? substr($rawPath, 7) : null,
            'saves/' . $rawPath,
        ])));

        foreach (['saves', 'local'] as $disk) {
            foreach ($variants as $variant) {
                try {
                    if (!Storage::disk($disk)->exists($variant)) {
                        continue;
                    }

                    return [
                        'disk' => $disk,
                        'path' => $variant,
                    ];
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        return null;
    }

    private function normalizeProvider(string $provider): string
    {
        $provider = strtolower(trim($provider));
        return $provider === 'onedrive' ? 'onedrive' : 'google';
    }
}
