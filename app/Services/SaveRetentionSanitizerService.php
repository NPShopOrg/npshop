<?php

namespace App\Services;

use App\Models\Save;
use App\Models\User;
use App\Models\UserSaveSanitizeOverride;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SaveRetentionSanitizerService
{
    public const MODE_KEEP_ALL = 'keep_all';
    public const MODE_KEEP_LAST = 'keep_last';
    public const MODE_KEEP_LAST_N = 'keep_last_n';

    public const VALID_MODES = [
        self::MODE_KEEP_ALL,
        self::MODE_KEEP_LAST,
        self::MODE_KEEP_LAST_N,
    ];

    public function __construct(
        private GoogleDriveProvider $googleDriveProvider,
        private OneDriveProvider $oneDriveProvider
    ) {
    }

    public function sanitizeForUserTitle(User $user, string $titleId): array
    {
        $normalizedTitleId = $this->normalizeTitleId($titleId);
        if ($normalizedTitleId === null) {
            return [
                'mode' => self::MODE_KEEP_ALL,
                'keep' => null,
                'scanned' => 0,
                'deleted' => 0,
                'skipped' => 0,
            ];
        }

        $policy = $this->resolvePolicy($user, $normalizedTitleId);
        if ($policy['mode'] === self::MODE_KEEP_ALL) {
            return [
                'mode' => $policy['mode'],
                'keep' => null,
                'scanned' => 0,
                'deleted' => 0,
                'skipped' => 0,
            ];
        }

        $keep = $policy['mode'] === self::MODE_KEEP_LAST
            ? 1
            : max(1, (int) ($policy['keep_n'] ?? 1));

        $rows = Save::query()
            ->where('user_id', $user->id)
            ->whereRaw('UPPER(TRIM(title_id)) = ?', [$normalizedTitleId])
            // NUNCA sanitizar/apagar cloud save NATIVO (NSO/olsc): o blob vive no B2 e o deleteRemote
            // daqui só conhece Google/OneDrive -> apagaria a linha e deixaria o blob ÓRFÃO no B2 (e o
            // usuário perderia o save da nuvem). A retenção do OLSC é do OlscSaveController (KEEP_PER_SLOT).
            ->excludeOlsc()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        if ($rows->isEmpty()) {
            return [
                'mode' => $policy['mode'],
                'keep' => $keep,
                'scanned' => $rows->count(),
                'deleted' => 0,
                'skipped' => 0,
            ];
        }

        $deleted = 0;
        $skipped = 0;
        foreach ($rows->groupBy(fn (Save $save): string => $this->profileKeyForSave($save)) as $profileRows) {
            if ($profileRows->count() <= $keep) {
                continue;
            }

            $candidates = $profileRows->slice($keep);
            foreach ($candidates as $save) {
                if ($this->deleteRemoteIfNeeded($user, $save) && $this->deleteLocalIfExists($save)) {
                    $save->delete();
                    $deleted++;
                    continue;
                }

                $skipped++;
            }
        }

        return [
            'mode' => $policy['mode'],
            'keep' => $keep,
            'scanned' => $rows->count(),
            'deleted' => $deleted,
            'skipped' => $skipped,
        ];
    }

    private function resolvePolicy(User $user, string $titleId): array
    {
        $normalizedTitleId = $this->normalizeTitleId($titleId);
        $override = UserSaveSanitizeOverride::query()
            ->where('user_id', $user->id)
            ->whereRaw('UPPER(TRIM(title_id)) = ?', [$normalizedTitleId])
            ->first();

        if ($override) {
            return [
                'mode' => $this->normalizeMode((string) $override->mode),
                'keep_n' => $this->normalizeKeepN($override->keep_n),
            ];
        }

        return [
            'mode' => $this->normalizeMode((string) ($user->save_sanitize_mode ?? self::MODE_KEEP_ALL)),
            'keep_n' => $this->normalizeKeepN($user->save_sanitize_keep_n),
        ];
    }

    private function normalizeMode(string $mode): string
    {
        $mode = strtolower(trim($mode));
        if (!in_array($mode, self::VALID_MODES, true)) {
            return self::MODE_KEEP_ALL;
        }

        return $mode;
    }

    private function normalizeKeepN($keepN): int
    {
        return max(1, min((int) ($keepN ?? 3), 100));
    }

    private function normalizeTitleId(string $titleId): ?string
    {
        $normalized = strtoupper(trim($titleId));
        if (!preg_match('/^[0-9A-F]{16}$/', $normalized)) {
            return null;
        }

        return $normalized;
    }

    private function profileKeyForSave(Save $save): string
    {
        $ownerId = (int) ($save->owner_id ?? 0);
        if ($ownerId > 0) {
            return 'owner:' . $ownerId;
        }

        $slot = strtoupper(trim((string) ($save->slot_name ?? '')));
        if ($slot !== '') {
            return 'slot:' . $slot;
        }

        return 'default';
    }

    private function deleteRemoteIfNeeded(User $user, Save $save): bool
    {
        $fileId = trim((string) ($save->gdrive_file_id ?? ''));
        if ($fileId === '') {
            return true;
        }

        $provider = strtolower(trim((string) ($save->storage_provider ?? $user->save_storage_provider ?? 'google')));
        $ok = false;

        if ($provider === 'onedrive') {
            $ok = $this->oneDriveProvider->deleteFileForUser($user, $fileId);
        } elseif ($provider === 'google') {
            $ok = $this->googleDriveProvider->deleteFileForUser($user, $fileId);
        } else {
            $ok = $this->googleDriveProvider->deleteFileForUser($user, $fileId)
                || $this->oneDriveProvider->deleteFileForUser($user, $fileId);
        }

        if (!$ok) {
            Log::warning('Save sanitize could not delete remote file', [
                'save_id' => $save->id,
                'user_id' => $user->id,
                'provider' => $provider,
                'file_id' => $fileId,
            ]);
        }

        return $ok;
    }

    private function deleteLocalIfExists(Save $save): bool
    {
        $path = trim((string) ($save->path ?? ''));
        if ($path === '') {
            return true;
        }

        $path = ltrim(str_replace('\\', '/', $path), '/');
        $variants = array_values(array_unique(array_filter([
            $path,
            str_starts_with($path, 'saves/') ? substr($path, 6) : null,
            str_starts_with($path, 'app/') ? substr($path, 4) : null,
            str_starts_with($path, 'public/') ? substr($path, 7) : null,
        ])));

        $disks = ['saves', 'local', config('filesystems.default', 'local')];
        foreach (array_unique($disks) as $disk) {
            foreach ($variants as $variant) {
                try {
                    if (Storage::disk($disk)->exists($variant)) {
                        return Storage::disk($disk)->delete($variant);
                    }
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        return true;
    }
}

