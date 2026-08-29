<?php

namespace App\Services;

use App\Models\HbAppBetaAccess;
use App\Models\HbAppRelease;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class HbAppUpdateService
{
    private const ALPHA_USER_ID = 4809;

    public function buildCheckPayload(
        ?User $user,
        string $deviceId,
        ?string $currentVersion,
        ?string $requestedChannel = null,
        string $currentChannel = 'stable',
        ?int $githubUserId = null
    ): array
    {
        $normalizedCurrent = $this->normalizeVersion($currentVersion);
        $betaEligible = $this->isBetaEligible($user, $deviceId);
        $alphaEligible = $this->isAlphaEligible($user);
        $channels = $betaEligible ? ['stable', 'beta'] : ['stable'];
        if ($alphaEligible && $this->hasActiveRelease(['alpha'], $githubUserId)) {
            $channels = ['alpha'];
        } elseif (in_array($requestedChannel, ['stable', 'beta'], true)) {
            $channels = [$requestedChannel];
        }
        $fallbackToStableFromInactiveBeta = false;

        if (
            $betaEligible
            && $normalizedCurrent !== null
            && $this->isInactiveCurrentBeta($normalizedCurrent)
            && !$this->hasNewerActiveBeta($normalizedCurrent)
        ) {
            $channels = ['stable'];
            $fallbackToStableFromInactiveBeta = true;
        }

        $release = $this->pickLatestRelease($channels, $githubUserId);
        $hasUpdate = false;
        $isForced = false;
        $updateRequired = false;
        $minSupported = null;

        if ($release) {
            $releaseVersion = $this->normalizeVersion((string) $release->version);
            $hasUpdate = $normalizedCurrent === null
                ? true
                : DeviceAuth::compareAppVersions($releaseVersion, $normalizedCurrent) > 0;

            // Explicit stable rollback request from a beta app should still offer
            // stable even when semantic version is lower than current beta.
            if (
                !$hasUpdate
                && $requestedChannel === 'stable'
                && $normalizedCurrent !== null
                && $currentChannel === 'beta'
                && (string) $release->channel === 'stable'
                && DeviceAuth::compareAppVersions($releaseVersion, $normalizedCurrent) !== 0
            ) {
                $hasUpdate = true;
            }

            // Explicit beta request from a stable app should still offer the
            // selected beta release even when its semantic value is below the
            // current stable version (e.g. 2.4.7-18 beta vs 2.4.7 stable).
            if (
                !$hasUpdate
                && $requestedChannel === 'beta'
                && $normalizedCurrent !== null
                && $currentChannel === 'stable'
                && (string) $release->channel === 'beta'
                && DeviceAuth::compareAppVersions($releaseVersion, $normalizedCurrent) !== 0
            ) {
                $hasUpdate = true;
            }

            if (
                !$hasUpdate
                && $fallbackToStableFromInactiveBeta
                && $normalizedCurrent !== null
                && (string) $release->channel === 'stable'
                && DeviceAuth::compareAppVersions($releaseVersion, $normalizedCurrent) !== 0
            ) {
                // Current app is on an inactive beta and there is no newer active beta:
                // offer the newest stable even if it is a lower semantic version.
                $hasUpdate = true;
            }

            $minSupported = $this->normalizeVersion((string) ($release->min_supported_version ?? ''));
            if ($minSupported !== null && $normalizedCurrent !== null) {
                $updateRequired = DeviceAuth::compareAppVersions($normalizedCurrent, $minSupported) < 0;
            }

            $isForced = $release->is_forced && ($hasUpdate || $updateRequired);
            $hasUpdate = $hasUpdate || $updateRequired;
        }

        return [
            'ok' => true,
            'current_version' => $normalizedCurrent,
            'has_update' => $hasUpdate,
            'update_required' => $updateRequired || $isForced,
            'is_forced' => $isForced,
            'beta_eligible' => $betaEligible,
            'alpha_eligible' => $alphaEligible,
            'available_channels' => $channels,
            'release' => $release ? [
                'id' => (int) $release->id,
                'channel' => (string) $release->channel,
                'version' => (string) $release->version,
                'download_url' => (string) $release->download_url,
                'changelog' => (string) ($release->changelog ?? ''),
                'is_forced' => (bool) $release->is_forced,
                'min_supported_version' => $minSupported,
                'published_at' => optional($release->published_at)->toIso8601String(),
                'source' => (string) ($release->source ?? ''),
            ] : null,
            'latest_version' => $release ? (string) $release->version : null,
            'download_url' => $release ? (string) $release->download_url : null,
            'channel' => $release ? (string) $release->channel : null,
            'changelog' => $release ? (string) ($release->changelog ?? '') : '',
            'min_supported_version' => $minSupported,
        ];
    }

    public function isBetaEligible(?User $user, string $deviceId): bool
    {
        $now = now();
        $normalizedDeviceId = strtoupper(trim($deviceId));

        if (!$user && $normalizedDeviceId === '') {
            return false;
        }

        return HbAppBetaAccess::query()
            ->where('is_active', true)
            ->where(function ($query) use ($user, $normalizedDeviceId) {
                if ($user) {
                    $query->orWhere(function ($scope) use ($user, $normalizedDeviceId) {
                        $scope->where('user_id', $user->id);

                        if ($normalizedDeviceId !== '') {
                            $scope->where(function ($deviceScope) use ($normalizedDeviceId) {
                                $deviceScope->whereRaw('UPPER(TRIM(COALESCE(device_id, ""))) = ?', [$normalizedDeviceId])
                                    ->orWhereNull('device_id')
                                    ->orWhereRaw('TRIM(COALESCE(device_id, "")) = ""');
                            });
                        }
                    });
                }

                if ($normalizedDeviceId !== '') {
                    $query->orWhere(function ($scope) use ($user, $normalizedDeviceId) {
                        $scope->whereRaw('UPPER(TRIM(COALESCE(device_id, ""))) = ?', [$normalizedDeviceId])
                            ->where(function ($ownerScope) use ($user) {
                                $ownerScope->whereNull('user_id');

                                if ($user) {
                                    $ownerScope->orWhere('user_id', $user->id);
                                }
                            });
                    });
                }
            })
            ->where(function ($query) use ($now) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', $now)
                    ->orWhereRaw("YEAR(expires_at) <= 0");
            })
            ->exists();
    }

    public function isAlphaEligible(?User $user): bool
    {
        return $user !== null && (int) $user->id === self::ALPHA_USER_ID;
    }

    public function pickLatestRelease(array $channels = ['stable'], ?int $githubUserId = null): ?HbAppRelease
    {
        $releases = $this->activeReleaseCandidates($channels, $githubUserId);

        if ($releases->isEmpty()) {
            return null;
        }

        return $this->sortReleasesByEffectiveVersion($releases)->first();
    }

    /**
     * Returns the releases shown in compact default views: latest stable and
     * latest beta, when those channels are available.
     *
     * @return Collection<int,HbAppRelease>
     */
    public function visibleActiveReleases(array $channels = ['stable'], ?int $githubUserId = null): Collection
    {
        return collect($channels)
            ->unique()
            ->values()
            ->map(fn (string $channel): ?HbAppRelease => $this->pickLatestRelease([$channel], $githubUserId))
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int,HbAppRelease>
     */
    private function activeReleaseCandidates(array $channels, ?int $githubUserId = null): Collection
    {
        return HbAppRelease::query()
            ->where('is_active', true)
            ->whereIn('channel', $channels)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(function ($q) use ($githubUserId) {
                $q->whereNull('required_github_user_id')
                  ->orWhere('required_github_user_id', $githubUserId);
            })
            ->get();
    }

    private function hasActiveRelease(array $channels, ?int $githubUserId = null): bool
    {
        return $this->activeReleaseCandidates($channels, $githubUserId)->isNotEmpty();
    }

    /**
     * @param Collection<int,HbAppRelease> $releases
     * @return Collection<int,HbAppRelease>
     */
    private function sortReleasesByEffectiveVersion(Collection $releases): Collection
    {
        return $releases
            ->sort(function (HbAppRelease $left, HbAppRelease $right): int {
                $versionCmp = DeviceAuth::compareAppVersions(
                    $this->normalizeVersion($right->version) ?? '0.0.0',
                    $this->normalizeVersion($left->version) ?? '0.0.0'
                );
                if ($versionCmp !== 0) {
                    return $versionCmp;
                }

                $publishedCmp = $this->comparePublishedAt($right->published_at, $left->published_at);
                if ($publishedCmp !== 0) {
                    return $publishedCmp;
                }

                return ((int) $right->id) <=> ((int) $left->id);
            })
            ->values();
    }

    private function normalizeVersion(?string $value): ?string
    {
        $trimmed = ltrim(trim((string) $value), "vV");
        if ($trimmed === '') {
            return null;
        }

        return $trimmed;
    }

    private function comparePublishedAt(?CarbonInterface $left, ?CarbonInterface $right): int
    {
        if ($left === null && $right === null) {
            return 0;
        }
        if ($left === null) {
            return -1;
        }
        if ($right === null) {
            return 1;
        }

        return $left->getTimestamp() <=> $right->getTimestamp();
    }

    private function isInactiveCurrentBeta(string $currentVersion): bool
    {
        $now = now();

        $matches = HbAppRelease::query()
            ->where('channel', 'beta')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now)
            ->get()
            ->filter(function (HbAppRelease $release) use ($currentVersion): bool {
                $normalized = $this->normalizeVersion((string) $release->version);
                return $normalized !== null && DeviceAuth::compareAppVersions($normalized, $currentVersion) === 0;
            });

        if ($matches->isEmpty()) {
            return false;
        }

        $hasActive = $matches->contains(fn (HbAppRelease $release): bool => (bool) $release->is_active);
        $hasInactive = $matches->contains(fn (HbAppRelease $release): bool => !(bool) $release->is_active);

        return $hasInactive && !$hasActive;
    }

    private function hasNewerActiveBeta(string $currentVersion): bool
    {
        return HbAppRelease::query()
            ->where('channel', 'beta')
            ->where('is_active', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->get()
            ->contains(function (HbAppRelease $release) use ($currentVersion): bool {
                $normalized = $this->normalizeVersion((string) $release->version);
                if ($normalized === null) {
                    return false;
                }

                return DeviceAuth::compareAppVersions($normalized, $currentVersion) > 0;
            });
    }
}
