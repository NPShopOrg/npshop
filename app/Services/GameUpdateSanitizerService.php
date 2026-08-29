<?php

namespace App\Services;

use App\Models\GameUpdate;
use App\Support\StorageProviderCatalog;
use Illuminate\Support\Collection;

class GameUpdateSanitizerService
{
    private const STANDARD_PROVIDERS = StorageProviderCatalog::COMMUNITY;

    /**
     * @param list<string> $titleIds
     * @return array<string,int>
     */
    public function sanitize(array $titleIds = [], bool $dryRun = false): array
    {
        $normalizedTitleIds = collect($titleIds)
            ->map(fn ($titleId) => strtoupper(trim((string) $titleId)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $query = GameUpdate::query()
            ->selectRaw('UPPER(TRIM(base_title_id)) as normalized_base_title_id')
            ->whereNotNull('base_title_id')
            ->whereRaw("TRIM(base_title_id) <> ''");

        if (!empty($normalizedTitleIds)) {
            $query->whereIn(\DB::raw('UPPER(TRIM(base_title_id))'), $normalizedTitleIds);
        }

        $baseTitleIds = $query
            ->distinct()
            ->pluck('normalized_base_title_id')
            ->map(fn ($titleId) => strtoupper(trim((string) $titleId)))
            ->filter()
            ->unique()
            ->values();

        $stats = [
            'titles_scanned' => 0,
            'rows_seen' => 0,
            'rows_kept' => 0,
            'rows_deleted' => 0,
        ];

        foreach ($baseTitleIds as $baseTitleId) {
            $stats['titles_scanned']++;

            $updates = GameUpdate::query()
                ->whereRaw('UPPER(TRIM(base_title_id)) = ?', [$baseTitleId])
                ->orderByDesc('version_int')
                ->orderByDesc('id')
                ->get();

            if ($updates->isEmpty()) {
                continue;
            }

            $stats['rows_seen'] += $updates->count();

            $keepIds = $this->resolveKeepIds($updates);
            $stats['rows_kept'] += count($keepIds);

            $toDelete = $updates->reject(fn (GameUpdate $row) => in_array((int) $row->id, $keepIds, true));

            foreach ($toDelete as $row) {
                if (!$dryRun) {
                    $row->delete();
                }
                $stats['rows_deleted']++;
            }
        }

        return $stats;
    }

    /**
     * @param Collection<int,GameUpdate> $updates
     * @return list<int>
     */
    private function resolveKeepIds(Collection $updates): array
    {
        $standard = $this->pickLatest($updates, self::STANDARD_PROVIDERS, [
            'google' => 0,
            'onedrive' => 1,
        ]);

        $premium = $this->pickLatest($updates, StorageProviderCatalog::premium(), [
            'b2' => 0,
        ]);

        $keep = collect([$standard, $premium])
            ->filter(fn ($row) => $row instanceof GameUpdate)
            ->map(fn (GameUpdate $row) => (int) $row->id)
            ->unique()
            ->values()
            ->all();

        if (!empty($keep)) {
            return $keep;
        }

        $fallback = $this->pickLatest($updates, [], []);
        if ($fallback instanceof GameUpdate) {
            return [(int) $fallback->id];
        }

        return [];
    }

    /**
     * @param Collection<int,GameUpdate> $updates
     */
    private function pickLatest(Collection $updates, array $providers, array $providerPriority): ?GameUpdate
    {
        $pool = $updates;
        if (!empty($providers)) {
            $pool = $pool->filter(function (GameUpdate $row) use ($providers): bool {
                $provider = strtolower(trim((string) ($row->storage_provider ?? '')));
                return in_array($provider, $providers, true);
            });
        }

        if ($pool->isEmpty()) {
            return null;
        }

        return $pool
            ->sort(function (GameUpdate $left, GameUpdate $right) use ($providerPriority) {
                $leftVersion = max(0, (int) ($left->version_int ?? 0));
                $rightVersion = max(0, (int) ($right->version_int ?? 0));
                if ($leftVersion !== $rightVersion) {
                    return $rightVersion <=> $leftVersion;
                }

                $leftProvider = strtolower(trim((string) ($left->storage_provider ?? '')));
                $rightProvider = strtolower(trim((string) ($right->storage_provider ?? '')));
                $leftRank = $providerPriority[$leftProvider] ?? 99;
                $rightRank = $providerPriority[$rightProvider] ?? 99;
                if ($leftRank !== $rightRank) {
                    return $leftRank <=> $rightRank;
                }

                return (int) ($right->id ?? 0) <=> (int) ($left->id ?? 0);
            })
            ->first();
    }

}

