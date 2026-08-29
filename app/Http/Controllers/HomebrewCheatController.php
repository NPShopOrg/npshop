<?php

namespace App\Http\Controllers;

use App\Services\DeviceAuth;
use App\Services\SwitchCheatResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class HomebrewCheatController extends Controller
{
    public function __construct(
        private DeviceAuth $deviceAuth,
        private SwitchCheatResolver $resolver
    ) {
    }

    public function resolve(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth, true), $auth['code'] ?? 400);
        }

        $titleId = (string) $request->query('title_id', '');
        $buildId = (string) $request->query('build_id', '');
        $includeAll = $request->boolean('include_all');

        try {
            $resolved = $this->resolver->resolve($titleId, $buildId, $includeAll);
        } catch (\Throwable $e) {
            Log::warning('hb_cheats_resolve_failed', ['title_id' => strtoupper(trim($titleId)), 'message' => $e->getMessage()]);
            return response()->json(['ok' => false, 'error' => 'cheat_resolve_failed', 'files' => []], 200);
        }
        $status = match ($resolved['error'] ?? null) {
            'invalid_title_id' => 422,
            'no_cheats_found', 'cheat_payload_unavailable' => 200,
            default => 200,
        };

        $files = is_array($resolved['files'] ?? null) ? $resolved['files'] : [];
        Log::info('hb_cheats_resolve', [
            'device_id' => (string) ($auth['device_id'] ?? ''),
            'user_id' => (int) ($auth['user']?->id ?? 0),
            'requested_title_id' => strtoupper(trim($titleId)),
            'requested_build_id' => strtoupper(trim($buildId)),
            'include_all' => $includeAll,
            'ok' => (bool) ($resolved['ok'] ?? false),
            'error' => (string) ($resolved['error'] ?? ''),
            'resolved_title_id' => (string) ($resolved['title_id'] ?? ''),
            'resolved_base_title_id' => (string) ($resolved['base_title_id'] ?? ''),
            'resolved_target_title_id' => (string) ($resolved['target_title_id'] ?? ''),
            'selected_build_id' => (string) ($resolved['selected_build_id'] ?? ''),
            'latest_build_id' => (string) ($resolved['latest_build_id'] ?? ''),
            'match_type' => (string) ($resolved['match_type'] ?? ''),
            'available_build_ids_count' => count((array) ($resolved['available_build_ids'] ?? [])),
            'files_count' => count($files),
            'file_build_ids' => array_values(array_filter(array_map(
                static fn ($item) => strtoupper(trim((string) (($item['build_id'] ?? '')))),
                $files
            ))),
            'file_title_ids' => array_values(array_filter(array_map(
                static fn ($item) => strtoupper(trim((string) (($item['title_id'] ?? '')))),
                $files
            ))),
            'file_sources' => array_values(array_filter(array_map(
                static fn ($item) => strtolower(trim((string) (($item['source'] ?? '')))),
                $files
            ))),
        ]);

        return response()->json($resolved, $status);
    }

    public function status(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth, true), $auth['code'] ?? 400);
        }

        $payload = $request->validate([
            'titles' => 'required|array|max:200',
            'titles.*.title_id' => 'required|string|size:16',
            'titles.*.active_build_id' => 'nullable|string|max:32',
            'titles.*.local_build_ids' => 'nullable|array',
            'titles.*.local_build_ids.*' => 'nullable|string|max:32',
        ]);

        $titleIds = collect($payload['titles'])
            ->map(fn (array $item) => nps_normalize_titleid((string) ($item['title_id'] ?? '')))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $baseStatusByTitle = $this->resolver->statusMany($titleIds);

        $data = [];
        foreach ($payload['titles'] as $item) {
            $titleId = nps_normalize_titleid((string) ($item['title_id'] ?? ''))
                ?? strtoupper(trim((string) ($item['title_id'] ?? '')));
            $activeBuildId = $this->normalizeBuildId($item['active_build_id'] ?? null);
            $localBuildIds = collect($item['local_build_ids'] ?? [])
                ->map(fn ($buildId) => $this->normalizeBuildId($buildId))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $baseStatus = $baseStatusByTitle[$titleId] ?? [
                'ok' => false,
                'error' => 'no_cheats_found',
                'title_id' => $titleId,
                'title' => null,
                'available_build_ids' => [],
                'latest_build_id' => null,
            ];
            $resolved = $this->resolver->statusFromBase($baseStatus, $activeBuildId, true);
            $availableBuildIds = collect($resolved['available_build_ids'] ?? [])
                ->map(fn ($buildId) => $this->normalizeBuildId($buildId))
                ->filter()
                ->unique()
                ->values()
                ->all();
            $hasCheatsAvailable = (bool) ($resolved['ok'] ?? false) && !empty($availableBuildIds);
            $selectedBuildId = $this->normalizeBuildId($resolved['selected_build_id'] ?? null)
                ?? ($availableBuildIds[0] ?? null);

            // Some remote cheat indexes can expose stale build IDs without payload.
            // Probe once (cached) to avoid presenting un-installable cheats to the app.
            if ($hasCheatsAvailable && $selectedBuildId !== null) {
                $probeCacheKey = 'hb_cheat_probe_' . $titleId . '_' . $selectedBuildId;
                $hasInstallablePayload = (bool) Cache::remember($probeCacheKey, now()->addMinutes(10), function () use ($titleId, $selectedBuildId) {
                    $probe = $this->resolver->resolve($titleId, $selectedBuildId, false);
                    return (bool) ($probe['ok'] ?? false) && !empty((array) ($probe['files'] ?? []));
                });

                if (!$hasInstallablePayload) {
                    $hasCheatsAvailable = false;
                    $availableBuildIds = [];
                    $selectedBuildId = null;
                    $resolved['error'] = 'cheat_payload_unavailable';
                }
            }

            $missingBuildIds = array_values(array_diff($availableBuildIds, $localBuildIds));
            $hasAnyCompatibleInstalled = !empty(array_intersect($availableBuildIds, $localBuildIds));
            $hasExactAvailable = $activeBuildId !== null && in_array($activeBuildId, $availableBuildIds, true);
            $hasExactInstalled = $activeBuildId !== null && in_array($activeBuildId, $localBuildIds, true);

            $data[] = [
                'requested_title_id' => $titleId,
                // UI/status matching should key by the exact requested title id.
                // Canonical base remains available in base_title_id.
                'title_id' => $titleId,
                'base_title_id' => $resolved['title_id'] ?? null,
                'target_title_id' => $resolved['target_title_id'] ?? null,
                'title' => $resolved['title'] ?? null,
                'ok' => (bool) ($resolved['ok'] ?? false),
                'active_build_id' => $activeBuildId,
                'selected_build_id' => $selectedBuildId,
                'latest_build_id' => $resolved['latest_build_id'] ?? null,
                'available_build_ids' => $availableBuildIds,
                'local_build_ids' => $localBuildIds,
                'missing_build_ids' => $missingBuildIds,
                'has_cheats_available' => $hasCheatsAvailable,
                'has_exact_available' => $hasExactAvailable,
                'has_exact_installed' => $activeBuildId === null ? $hasAnyCompatibleInstalled : $hasExactInstalled,
                'has_cheat_update' => $hasCheatsAvailable
                    ? ($activeBuildId === null
                        ? !$hasAnyCompatibleInstalled
                        : (!empty($missingBuildIds) || ($hasExactAvailable && !$hasExactInstalled)))
                    : false,
                'match_type' => $resolved['match_type'] ?? null,
                'error' => $resolved['error'] ?? null,
            ];
        }

        Log::info('hb_cheats_status', [
            'device_id' => (string) ($auth['device_id'] ?? ''),
            'user_id' => (int) ($auth['user']?->id ?? 0),
            'requested_titles_count' => count($payload['titles'] ?? []),
            'resolved_titles_count' => count($data),
            'available_titles_count' => collect($data)->where('has_cheats_available', true)->count(),
            'update_titles_count' => collect($data)->where('has_cheat_update', true)->count(),
            'exact_titles_count' => collect($data)->where('has_exact_available', true)->count(),
            'sample' => collect($data)->take(10)->map(fn (array $row) => [
                'title_id' => (string) ($row['title_id'] ?? ''),
                'active_build_id' => (string) ($row['active_build_id'] ?? ''),
                'selected_build_id' => (string) ($row['selected_build_id'] ?? ''),
                'match_type' => (string) ($row['match_type'] ?? ''),
                'has_cheats_available' => (bool) ($row['has_cheats_available'] ?? false),
                'has_cheat_update' => (bool) ($row['has_cheat_update'] ?? false),
                'local_build_ids' => array_values((array) ($row['local_build_ids'] ?? [])),
                'error' => (string) ($row['error'] ?? ''),
            ])->values()->all(),
        ]);

        return response()->json([
            'ok' => true,
            'count' => count($data),
            'data' => $data,
        ]);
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
