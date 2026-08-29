<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GameUpdate;
use App\Support\StorageProviderCatalog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ConsoleUpdateAvailabilityService
{
    public function buildForInstalledGames(User $user, string $deviceId, array $installedGames): array
    {
        $normalized = collect($installedGames)
            ->map(function ($item) {
                if (!is_array($item)) {
                    return null;
                }

                $titleId = $this->normalizeTitleId((string) ($item['title_id'] ?? ''));
                if ($titleId === null) {
                    return null;
                }

                $installedVersionInt = (int) ($item['installed_update_version_int'] ?? 0);
                if ($installedVersionInt <= 0) {
                    $installedVersionInt = $this->inferVersionInt((string) ($item['version'] ?? ''));
                }

                return [
                    'title_id' => $titleId,
                    'installed_update_version_int' => max(0, $installedVersionInt),
                ];
            })
            ->filter()
            ->keyBy('title_id');

        if ($normalized->isEmpty()) {
            return [];
        }

        $titleIds = $normalized->keys()->values()->all();
        $includePremiumLibrary = $user->isPremiumLibraryActiveOnConsole();

        $baseScope = function ($query) use ($user, $includePremiumLibrary) {
            $query->where('status', 'active')
                
                ->where(function ($sub) use ($user, $includePremiumLibrary) {
                    $sub->where('user_id', $user->id);

                    if ($includePremiumLibrary) {
                        // game_shares deixou de ser requisito: a biblioteca premium
                        // considera todo jogo em storage premium (jogos via pipeline/
                        // contrib não criam share).
                        $sub->orWhere(function ($premiumSub) {
                            $premiumSub->whereIn('storage_provider', StorageProviderCatalog::premium());
                        });
                    }
                });
        };

        $updatesByBase = GameUpdate::query()
            ->whereIn('base_title_id', $titleIds)
            ->whereHas('game', $baseScope)
            ->when(
                $includePremiumLibrary,
                fn ($query) => $query->whereIn('storage_provider', StorageProviderCatalog::premium()),
                fn ($query) => $query->whereNotIn('storage_provider', StorageProviderCatalog::premium())
            )
            ->orderBy('base_title_id')
            ->orderByDesc('version_int')
            ->get()
            ->groupBy(fn ($update) => strtoupper(trim((string) ($update->base_title_id ?? ''))))
            ->map(function ($group) {
                return collect($group)
                    ->filter(fn ($update) => $this->isValidUpdate($update))
                    ->sortByDesc(fn ($update) => $this->inferUpdateVersionInt($update))
                    ->first();
            });

        $payload = [];
        foreach ($titleIds as $titleId) {
            $latestUpdate = $updatesByBase->get($titleId);
            if (!$latestUpdate) {
                continue;
            }

            $installedVersionInt = (int) ($normalized->get($titleId)['installed_update_version_int'] ?? 0);
            $latestVersionInt = $this->inferUpdateVersionInt($latestUpdate);
            if ($latestVersionInt <= 0 || $latestVersionInt <= $installedVersionInt) {
                continue;
            }

            $payload[] = [
                'title_id' => $titleId,
                'has_update' => true,
                'installed_update_version_int' => $installedVersionInt,
                'latest_update_version_int' => $latestVersionInt,
                'pending_update' => $this->serializeUpdate($latestUpdate, $deviceId),
            ];
        }

        return $payload;
    }

    private function normalizeTitleId(string $raw): ?string
    {
        $value = strtoupper(trim($raw));
        if ($value === '') {
            return null;
        }

        if (preg_match('/([A-F0-9]{16})/', $value, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private function inferVersionInt(string $version): int
    {
        if (preg_match('/(\d+)/', strtoupper(trim($version)), $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function inferContentTitleId(object $model): string
    {
        $candidates = [
            (string) ($model->program_id ?? ''),
            (string) ($model->titleid ?? ''),
            (string) ($model->filename ?? ''),
            (string) ($model->url ?? ''),
            (string) ($model->base_title_id ?? ''),
        ];

        foreach ($candidates as $candidate) {
            $decoded = strtoupper(rawurldecode($candidate));
            if (preg_match('/(?<![A-F0-9])([A-F0-9]{16})(?![A-F0-9])/', $decoded, $matches)) {
                return $matches[1];
            }
        }

        return '';
    }

    private function inferUpdateVersionInt(object $update): int
    {
        $versionInt = (int) ($update->version_int ?? 0);
        if ($versionInt > 0) {
            return $versionInt;
        }

        $versionLabel = trim((string) ($update->version ?? ''));
        if (preg_match('/(\d+)/', $versionLabel, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function inferUpdateVersionLabel(object $update): string
    {
        $version = trim((string) ($update->version ?? ''));
        if ($version !== '') {
            return $version;
        }

        $versionInt = $this->inferUpdateVersionInt($update);
        return $versionInt > 0 ? ('v' . $versionInt) : '';
    }

    private function inferUpdatePathVersionInts(object $update): array
    {
        $candidate = implode(' ', array_filter([
            (string) ($update->filename ?? ''),
            rawurldecode((string) parse_url((string) ($update->url ?? ''), PHP_URL_PATH)),
        ], fn ($part) => trim((string) $part) !== ''));

        if (!preg_match_all('/(?:^|[\[(_\s\/.-])v(\d{5,10})(?=[\]\s_.-]|$)/i', $candidate, $matches)) {
            return [];
        }

        $versions = [];
        foreach ($matches[1] as $version) {
            $versionInt = (int) $version;
            if ($versionInt > 0) {
                $versions[$versionInt] = $versionInt;
            }
        }

        return array_values($versions);
    }

    private function updateMatchesDeclaredVersion(object $update): bool
    {
        $declaredVersionInt = $this->inferUpdateVersionInt($update);
        if ($declaredVersionInt <= 0) {
            return false;
        }

        $pathVersionInts = $this->inferUpdatePathVersionInts($update);
        if ($pathVersionInts === []) {
            return true;
        }

        foreach ($pathVersionInts as $pathVersionInt) {
            if ($pathVersionInt !== $declaredVersionInt) {
                return false;
            }
        }

        return true;
    }

    private function isValidUpdate(object $update): bool
    {
        return trim((string) ($update->url ?? '')) !== ''
            && trim((string) ($update->base_title_id ?? '')) !== ''
            && $this->inferContentTitleId($update) !== ''
            && $this->inferUpdateVersionInt($update) > 0
            && $this->updateMatchesDeclaredVersion($update);
    }

    private function resolvePublishedSize(object $update): int
    {
        $sizeBytes = (int) ($update->size_bytes ?? 0);
        if ($sizeBytes > 0) {
            return $sizeBytes;
        }

        return (int) ($update->fileSize ?? 0);
    }

    private function buildDownloadUrl(int $updateId, string $deviceId): string
    {
        $url = url("/download/update/{$updateId}");
        if ($deviceId === '') {
            return $url;
        }

        $separator = str_contains($url, '?') ? '&' : '?';
        return $url . $separator . 'device_id=' . rawurlencode($deviceId);
    }

    private function serializeUpdate(object $update, string $deviceId): array
    {
        $titleId = $this->inferContentTitleId($update);
        $versionInt = $this->inferUpdateVersionInt($update);
        $version = $this->inferUpdateVersionLabel($update);

        return [
            'id' => (int) ($update->id ?? 0),
            'content_type' => 'update',
            'titleid' => $titleId,
            'program_id' => $titleId,
            'base_title_id' => (string) ($update->base_title_id ?? ''),
            'filename' => (string) ($update->filename ?? ''),
            'name' => $version !== '' ? $version : (string) ($update->filename ?? ''),
            'version' => $version,
            'version_int' => $versionInt,
            'url' => $this->buildDownloadUrl((int) ($update->id ?? 0), $deviceId),
            'size' => $this->resolvePublishedSize($update),
        ];
    }
}
