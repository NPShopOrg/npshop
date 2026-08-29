<?php

namespace App\Services;

use App\Models\HbDlcModRequirement;
use App\Models\HbModPack;

class HbModPackService
{
    public function resolve(string $titleId, ?string $buildId = null, bool $includeAll = false, ?string $appVersion = null, ?string $modId = null): array
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if ($normalizedTitleId === null) {
            return [
                'ok' => false,
                'error' => 'invalid_title_id',
                'title_id' => strtoupper(trim($titleId)),
                'requested_build_id' => $this->normalizeBuildId($buildId),
                'packs' => [],
            ];
        }

        $normalizedBuildId = $this->normalizeBuildId($buildId);
        $requestedModId = trim((string) ($modId ?? ''));

        $packs = HbModPack::query()
            ->where('is_active', true)
            ->where('base_title_id', $normalizedTitleId)
            ->where(function ($query) {
                $query->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        $filtered = $packs
            ->filter(fn (HbModPack $pack) => $this->matchesBuild($pack, $normalizedBuildId))
            ->filter(fn (HbModPack $pack) => $this->matchesPackIdentifier($pack, $requestedModId))
            ->filter(fn (HbModPack $pack) => $this->isAppVersionCompatible($pack, $appVersion))
            ->values();

        if ($filtered->isEmpty()) {
            return [
                'ok' => false,
                'error' => 'no_mod_packs_found',
                'title_id' => $normalizedTitleId,
                'requested_build_id' => $normalizedBuildId,
                'requested_mod_id' => $requestedModId,
                'packs' => [],
            ];
        }

        $packsPayload = $filtered->map(fn (HbModPack $pack) => $this->toPayload($pack, $normalizedBuildId))->values()->all();

        return [
            'ok' => true,
            'title_id' => $normalizedTitleId,
            'requested_build_id' => $normalizedBuildId,
            'requested_mod_id' => $requestedModId,
            'selected_pack' => $includeAll ? null : ($packsPayload[0] ?? null),
            'packs' => $includeAll ? $packsPayload : array_slice($packsPayload, 0, 1),
            'count' => $includeAll ? count($packsPayload) : min(1, count($packsPayload)),
        ];
    }

    public function status(array $titles, ?string $appVersion = null): array
    {
        $normalizedTitleIds = collect($titles)
            ->map(fn (array $item) => nps_normalize_titleid((string) ($item['title_id'] ?? '')))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $packMap = HbModPack::query()
            ->where('is_active', true)
            ->whereIn('base_title_id', $normalizedTitleIds)
            ->where(function ($query) {
                $query->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (HbModPack $pack) => $this->isAppVersionCompatible($pack, $appVersion))
            ->groupBy('base_title_id');

        $data = [];

        foreach ($titles as $item) {
            $titleId = nps_normalize_titleid((string) ($item['title_id'] ?? ''));
            if ($titleId === null) {
                $raw = strtoupper(trim((string) ($item['title_id'] ?? '')));
                $data[] = [
                    'title_id' => $raw,
                    'ok' => false,
                    'error' => 'invalid_title_id',
                    'active_build_id' => $this->normalizeBuildId($item['active_build_id'] ?? null),
                    'available_pack_versions' => [],
                    'local_pack_versions' => [],
                    'missing_pack_versions' => [],
                    'has_mod_packs_available' => false,
                    'has_mod_pack_update' => false,
                    'packs' => [],
                ];
                continue;
            }

            $activeBuildId = $this->normalizeBuildId($item['active_build_id'] ?? ($item['active_bid'] ?? null));
            $localPackVersions = collect($item['local_pack_versions'] ?? [])
                ->map(fn ($version) => trim((string) $version))
                ->filter(fn ($version) => $version !== '')
                ->unique()
                ->values()
                ->all();

            $packs = collect($packMap->get($titleId, collect()))
                ->filter(fn (HbModPack $pack) => $this->matchesBuild($pack, $activeBuildId))
                ->values();

            $availablePackVersions = $packs
                ->pluck('version')
                ->map(fn ($version) => trim((string) $version))
                ->filter(fn ($version) => $version !== '')
                ->unique()
                ->values()
                ->all();

            $missingPackVersions = array_values(array_diff($availablePackVersions, $localPackVersions));

            $data[] = [
                'title_id' => $titleId,
                'ok' => true,
                'error' => null,
                'active_build_id' => $activeBuildId,
                'latest_pack_version' => $availablePackVersions[0] ?? null,
                'available_pack_versions' => $availablePackVersions,
                'local_pack_versions' => $localPackVersions,
                'missing_pack_versions' => $missingPackVersions,
                'has_mod_packs_available' => !empty($availablePackVersions),
                'has_mod_pack_update' => !empty($missingPackVersions),
                'packs' => $packs->map(fn (HbModPack $pack) => $this->toPayload($pack, $activeBuildId))->values()->all(),
            ];
        }

        return [
            'ok' => true,
            'count' => count($data),
            'data' => $data,
        ];
    }

    public function requiredForDlc(
        ?string $baseTitleId,
        ?string $dlcProgramId,
        ?string $buildId = null,
        ?string $appVersion = null
    ): array {
        $base = nps_normalize_titleid((string) $baseTitleId);
        $dlc = nps_normalize_titleid((string) $dlcProgramId);
        $normalizedBuildId = $this->normalizeBuildId($buildId);

        if ($base === null || $dlc === null) {
            return [];
        }

        return HbDlcModRequirement::query()
            ->where('is_required', true)
            ->where('base_title_id', $base)
            ->where('dlc_program_id', $dlc)
            ->with(['pack' => function ($query) {
                $query->where('is_active', true)
                    ->where(function ($inner) {
                        $inner->whereNull('published_at')
                            ->orWhere('published_at', '<=', now());
                    })
                    ->orderByDesc('published_at')
                    ->orderByDesc('id');
            }])
            ->get()
            ->map(fn (HbDlcModRequirement $requirement) => $requirement->pack)
            ->filter(fn ($pack) => $pack instanceof HbModPack)
            ->filter(fn (HbModPack $pack) => $this->matchesBuild($pack, $normalizedBuildId))
            ->filter(fn (HbModPack $pack) => $this->isAppVersionCompatible($pack, $appVersion))
            ->unique('id')
            ->values()
            ->map(fn (HbModPack $pack) => $this->toPayload($pack, $normalizedBuildId))
            ->all();
    }

    private function matchesPackIdentifier(HbModPack $pack, ?string $modId): bool
    {
        $requested = strtolower(trim((string) ($modId ?? '')));
        if ($requested === '') {
            return true;
        }

        return $requested === strtolower((string) $pack->slug)
            || $requested === (string) $pack->id;
    }

    private function toPayload(HbModPack $pack, ?string $requestedBuildId): array
    {
        $files = collect(is_array($pack->files) ? $pack->files : [])
            ->map(function ($file) use ($pack) {
                if (!is_array($file)) {
                    return $file;
                }
                $file['storage_path'] = $this->canonicalStoragePath((string) ($file['path'] ?? ''));
                $file['path'] = $file['storage_path'] ?: (string) ($file['path'] ?? '');
                $file['download_url'] = route('hb.mods.download', ['pack' => $pack->id]);
                $file['url'] = $file['download_url'];
                return $file;
            })
            ->values()
            ->all();

        $targetBuildIds = collect($pack->target_build_ids ?? [])
            ->map(fn ($buildId) => $this->normalizeBuildId((string) $buildId))
            ->filter()
            ->values()
            ->all();

        return [
            'id' => (int) $pack->id,
            'slug' => (string) $pack->slug,
            'name' => (string) $pack->name,
            'description' => $pack->description,
            'base_title_id' => (string) $pack->base_title_id,
            'version' => (string) $pack->version,
            'target_build_ids' => $targetBuildIds,
            'target_bids' => $targetBuildIds,
            'files' => $files,
            'download_url' => $files[0]['download_url'] ?? null,
            'install_instructions' => is_array($pack->install_instructions) ? $pack->install_instructions : [],
            'rollback_instructions' => is_array($pack->rollback_instructions) ? $pack->rollback_instructions : [],
            'manifest_sha256' => $pack->manifest_sha256,
            'min_app_version' => $pack->min_app_version,
            'published_at' => optional($pack->published_at)->toIso8601String(),
            'build_match' => $this->matchesBuild($pack, $requestedBuildId),
        ];
    }

    private function canonicalStoragePath(string $path): string
    {
        $path = ltrim(trim($path), '/');
        if ($path !== '' && str_starts_with($path, 'mods/')) {
            return 'site/' . $path;
        }
        return $path;
    }

    public function list(?string $term = null, int $limit = 12): \Illuminate\Pagination\LengthAwarePaginator
    {
        $query = HbModPack::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });

        if ($term !== null && $term !== '') {
            $normalized = nps_normalize_titleid($term);
            $query->where(function ($inner) use ($term, $normalized) {
                $inner->where('name', 'like', '%' . $term . '%')
                    ->orWhere('description', 'like', '%' . $term . '%')
                    ->orWhere('slug', 'like', '%' . $term . '%');
                
                if ($normalized !== null) {
                    $inner->orWhere('base_title_id', $normalized);
                }
            });
        }

        return $query->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($limit)
            ->withQueryString();
    }

    public function listByTitleId(string $titleId, int $limit = 24): \Illuminate\Pagination\LengthAwarePaginator
    {
        $normalized = nps_normalize_titleid($titleId);

        $query = HbModPack::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });

        if ($normalized !== null) {
            $query->where('base_title_id', $normalized);
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($limit)
            ->withQueryString();
    }

    private function matchesBuild(HbModPack $pack, ?string $buildId): bool
    {
        $targetBuildIds = collect($pack->target_build_ids ?? [])
            ->map(fn ($target) => $this->normalizeBuildId((string) $target))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($targetBuildIds)) {
            return true;
        }

        if ($buildId === null) {
            return true;
        }

        return in_array($buildId, $targetBuildIds, true);
    }

    private function isAppVersionCompatible(HbModPack $pack, ?string $appVersion): bool
    {
        $minimum = DeviceAuth::normalizeAppVersion((string) ($pack->min_app_version ?? ''));
        $current = DeviceAuth::normalizeAppVersion((string) ($appVersion ?? ''));

        if ($minimum === null || $current === null) {
            return true;
        }

        return version_compare($current, $minimum, '>=');
    }

    private function normalizeBuildId(?string $buildId): ?string
    {
        $raw = strtoupper(trim((string) $buildId));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/([A-F0-9]{16})/', $raw, $matches)) {
            return $matches[1];
        }

        return null;
    }
}
