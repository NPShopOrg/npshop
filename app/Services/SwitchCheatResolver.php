<?php

namespace App\Services;

use App\Models\Cheat;
use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class SwitchCheatResolver
{
    private ?string $cheatSlipsApiToken = null;

    public function __construct(private readonly CheatTextSanitizer $cheatTextSanitizer)
    {
    }

    public function statusMany(array $titleIds, bool $allowNetwork = true): array
    {
        $requestedMap = collect($titleIds)
            ->map(function ($titleId) {
                $normalizedRequested = nps_normalize_titleid((string) $titleId);
                if ($normalizedRequested === null) {
                    return null;
                }

                $canonicalBase = $this->canonicalBaseTitleId($normalizedRequested);
                if ($canonicalBase === null) {
                    return null;
                }

                return [
                    'requested' => $normalizedRequested,
                    'canonical' => $canonicalBase,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $canonicalTitleIds = collect($requestedMap)
            ->pluck('canonical')
            ->unique()
            ->values()
            ->all();

        if ($canonicalTitleIds === []) {
            return [];
        }

        $versions = $this->loadVersionsIndex($allowNetwork);
        $baseResult = [];

        foreach ($canonicalTitleIds as $titleId) {
            $entry = is_array($versions[$titleId] ?? null) ? $versions[$titleId] : [];
            $title = trim((string) ($entry['title'] ?? ''));
            $available = $this->collectAvailableBuilds($titleId, $entry);

            if ($available === []) {
                $baseResult[$titleId] = [
                    'ok' => false,
                    'error' => 'no_cheats_found',
                    'title_id' => $titleId,
                    'title' => $title !== '' ? $title : null,
                    'available_build_ids' => [],
                    'latest_build_id' => $this->resolveLatestBuildId($entry),
                ];
                continue;
            }

            $baseResult[$titleId] = [
                'ok' => true,
                'title_id' => $titleId,
                'target_title_id' => $this->cheatTargetTitleId($titleId),
                'title' => $title !== '' ? $title : null,
                'available_build_ids' => array_values(array_map(
                    static fn (array $item) => $item['build_id'],
                    $available
                )),
                'latest_build_id' => $this->resolveLatestBuildId($entry),
            ];
        }

        $result = [];
        foreach ($requestedMap as $item) {
            $requestedTitleId = (string) ($item['requested'] ?? '');
            $canonicalTitleId = (string) ($item['canonical'] ?? '');
            if ($requestedTitleId === '' || $canonicalTitleId === '') {
                continue;
            }

            $status = $baseResult[$canonicalTitleId] ?? [
                'ok' => false,
                'error' => 'no_cheats_found',
                'title_id' => $canonicalTitleId,
                'title' => null,
                'available_build_ids' => [],
                'latest_build_id' => null,
            ];

            $result[$requestedTitleId] = $status;
        }

        return $result;
    }

    public function buildIdForVersion(string $titleId, ?int $versionInt): ?string
    {
        $titleId = $this->canonicalBaseTitleId($titleId) ?? '';
        if ($titleId === '' || (int) $versionInt <= 0) {
            return null;
        }

        $versions = $this->loadVersionsIndex();
        $entry = is_array($versions[$titleId] ?? null) ? $versions[$titleId] : [];
        $buildId = $entry[(string) $versionInt] ?? $entry[(int) $versionInt] ?? null;

        return $this->normalizeBuildId(is_string($buildId) ? $buildId : null);
    }

    public function status(string $titleId, ?string $buildId = null, bool $includeAll = false): array
    {
        $titleId = $this->canonicalBaseTitleId($titleId) ?? '';

        if ($titleId === '') {
            return [
                'ok' => false,
                'error' => 'invalid_title_id',
                'title_id' => null,
                'available_build_ids' => [],
            ];
        }

        $statusMap = $this->statusMany([$titleId], true);
        $baseStatus = $statusMap[$titleId] ?? [
            'ok' => false,
            'error' => 'no_cheats_found',
            'title_id' => $titleId,
            'title' => null,
            'available_build_ids' => [],
            'latest_build_id' => null,
        ];

        return $this->statusFromBase($baseStatus, $buildId, $includeAll);
    }

    public function statusFromBase(array $baseStatus, ?string $buildId = null, bool $includeAll = false): array
    {
        if (!((bool) ($baseStatus['ok'] ?? false))) {
            return [
                'ok' => false,
                'error' => (string) ($baseStatus['error'] ?? 'no_cheats_found'),
                'title_id' => $baseStatus['title_id'] ?? null,
                'title' => $baseStatus['title'] ?? null,
                'available_build_ids' => [],
            ];
        }

        $buildId = $this->normalizeBuildId($buildId);
        $availableBuildIds = array_values(array_filter(
            array_map(fn ($item) => $this->normalizeBuildId((string) $item), (array) ($baseStatus['available_build_ids'] ?? []))
        ));
        $selectedBuildId = null;
        $matchType = 'latest';

        if ($buildId !== null) {
            foreach ($availableBuildIds as $candidateBuildId) {
                if ($candidateBuildId === $buildId) {
                    $selectedBuildId = $candidateBuildId;
                    $matchType = 'exact';
                    break;
                }
            }
        }

        if ($selectedBuildId === null && !$includeAll) {
            $selectedBuildId = $availableBuildIds[0] ?? null;
        } elseif ($selectedBuildId === null && $includeAll) {
            $matchType = 'all';
        }

        return [
            'ok' => true,
            'title_id' => $baseStatus['title_id'] ?? null,
            'target_title_id' => $this->cheatTargetTitleId((string) ($baseStatus['title_id'] ?? '')),
            'title' => $baseStatus['title'] ?? null,
            'requested_build_id' => $buildId,
            'selected_build_id' => $matchType === 'all' ? null : $selectedBuildId,
            'latest_build_id' => $baseStatus['latest_build_id'] ?? null,
            'match_type' => $matchType,
            'available_build_ids' => $availableBuildIds,
            'files' => [],
        ];
    }

    public function resolve(string $titleId, ?string $buildId = null, bool $includeAll = false): array
    {
        $status = $this->status($titleId, $buildId, $includeAll);
        if (!($status['ok'] ?? false)) {
            $status['files'] = [];
            return $status;
        }

        $titleId = (string) $status['title_id'];
        $targetTitleId = $this->cheatTargetTitleId($titleId);
        $title = trim((string) ($status['title'] ?? ''));
        $latestBuildId = $status['latest_build_id'] ?? null;
        $requestedBuildId = $status['requested_build_id'] ?? null;
        $matchType = (string) ($status['match_type'] ?? 'latest');
        $availableBuildIds = is_array($status['available_build_ids'] ?? null)
            ? $status['available_build_ids']
            : [];

        $versions = $this->loadVersionsIndex();
        $entry = is_array($versions[$titleId] ?? null) ? $versions[$titleId] : [];
        $latestVersion = isset($entry['latest']) ? (int) $entry['latest'] : null;
        // Fast path: if a build was requested, try it immediately to avoid long scans/timeouts.
        if ($requestedBuildId !== null) {
            $directCode = $this->loadCheatText($titleId, $requestedBuildId);
            if (is_string($directCode) && trim($directCode) !== '') {
                return [
                    'ok' => true,
                    'title_id' => $titleId,
                    'base_title_id' => $titleId,
                    'target_title_id' => $targetTitleId,
                    'title' => $title !== '' ? $title : ($this->extractDisplayTitle($directCode) ?: null),
                    'requested_build_id' => $requestedBuildId,
                    'selected_build_id' => $requestedBuildId,
                    'latest_build_id' => $latestBuildId,
                    'match_type' => 'exact',
                    'available_build_ids' => $availableBuildIds,
                    'files' => [[
                        'build_id' => $requestedBuildId,
                        'title_id' => $titleId,
                        'base_title_id' => $titleId,
                        'version' => $this->findVersionForBuildId($entry, $requestedBuildId),
                        'is_latest' => $latestBuildId !== null && $requestedBuildId === $latestBuildId,
                        'code' => $directCode,
                        'source' => 'direct',
                        'source_url' => null,
                    ]],
                ];
            }
        }

        $available = $this->collectResolvableBuilds($titleId, $entry);

        $selected = [];
        if ($matchType === 'all') {
            $selected = $available;
        } else {
            if ($requestedBuildId !== null) {
                $selected = $this->rankFallbackCandidatesForRequestedBuild($available, $entry, $requestedBuildId);
            } else {
                $selected = array_values(array_filter(
                    $available,
                    static fn (array $item) => $item['build_id'] === ($status['selected_build_id'] ?? null)
                ));
            }

            // If the selected/latest BID has no payload available, walk the remaining
            // compatible builds before failing the resolve. This keeps server-defined
            // compatibility while avoiding false 404s when the latest index entry is stale.
            if ($selected === []) {
                $selected = $available;
            }
        }

        $files = [];
        $maxFiles = $includeAll ? 8 : 1;
        foreach ($selected as $item) {
            $code = $this->loadCheatText($titleId, $item['build_id']);
            if ($code === null || trim($code) === '') {
                continue;
            }

            $resolvedTitle = $title !== '' ? $title : $this->extractDisplayTitle($code);
            $files[] = [
                'build_id' => $item['build_id'],
                'title_id' => $titleId,
                'base_title_id' => $titleId,
                'version' => $item['version'],
                'is_latest' => $latestVersion !== null && $item['version'] === $latestVersion,
                'code' => $code,
                'source' => $item['source'],
                'source_url' => $item['source_url'],
            ];

            if ($resolvedTitle !== '') {
                $title = $resolvedTitle;
            }

            if ($matchType !== 'all') {
                break;
            }

            if (count($files) >= $maxFiles) {
                break;
            }
        }

        if ($files === []) {
            return [
                'ok' => false,
                'error' => 'cheat_payload_unavailable',
                'title_id' => $titleId,
                'title' => $title !== '' ? $title : null,
                'requested_build_id' => $requestedBuildId,
                'available_build_ids' => array_values(array_map(
                    static fn (array $item) => $item['build_id'],
                    $available
                )),
                'files' => [],
            ];
        }

        $resolvedMatchType = $matchType;
        if ($requestedBuildId !== null) {
            $resolvedBuildId = (string) ($files[0]['build_id'] ?? '');
            if ($resolvedBuildId !== '' && $resolvedBuildId !== $requestedBuildId) {
                $requestedVersion = $this->findVersionForBuildId($entry, $requestedBuildId);
                $resolvedVersion = isset($files[0]['version']) && is_numeric($files[0]['version'])
                    ? (int) $files[0]['version']
                    : null;

                if ($latestBuildId !== null && $resolvedBuildId === $latestBuildId) {
                    $resolvedMatchType = 'fallback_latest';
                } elseif ($requestedVersion !== null && $resolvedVersion !== null) {
                    if ($resolvedVersion < $requestedVersion) {
                        $resolvedMatchType = 'fallback_older';
                    } elseif ($resolvedVersion > $requestedVersion) {
                        $resolvedMatchType = 'fallback_newer';
                    } else {
                        $resolvedMatchType = 'compatible';
                    }
                } else {
                    $resolvedMatchType = 'compatible';
                }
            }
        }

        return [
            'ok' => true,
            'title_id' => $titleId,
            'base_title_id' => $titleId,
            'target_title_id' => $targetTitleId,
            'title' => $title !== '' ? $title : null,
            'requested_build_id' => $requestedBuildId,
            'selected_build_id' => $matchType === 'all' ? null : $files[0]['build_id'],
            'latest_build_id' => $latestBuildId,
            'match_type' => $resolvedMatchType,
            'available_build_ids' => $availableBuildIds,
            'files' => $files,
        ];
    }

    private function collectAvailableBuilds(string $titleId, array $entry): array
    {
        $items = [];
        $seen = [];

        $ultrahandLocalDir = $this->localUltrahandDir($titleId);
        if ($ultrahandLocalDir !== null) {
            foreach (glob($ultrahandLocalDir . DIRECTORY_SEPARATOR . '*.ini') ?: [] as $filePath) {
                $buildId = $this->normalizeBuildId(pathinfo($filePath, PATHINFO_FILENAME));
                if ($buildId === null || isset($seen[$buildId])) {
                    continue;
                }

                $version = $this->findVersionForBuildId($entry, $buildId);
                $items[] = [
                    'build_id' => $buildId,
                    'version' => $version,
                    'source' => 'ultrahand_local',
                    'source_url' => null,
                ];
                $seen[$buildId] = true;
            }
        }

        $localDir = $this->localCheatDir($titleId);
        if ($localDir !== null) {
            foreach (glob($localDir . DIRECTORY_SEPARATOR . '*.txt') ?: [] as $filePath) {
                $buildId = $this->normalizeBuildId(pathinfo($filePath, PATHINFO_FILENAME));
                if ($buildId === null || isset($seen[$buildId])) {
                    continue;
                }

                $version = $this->findVersionForBuildId($entry, $buildId);
                $items[] = [
                    'build_id' => $buildId,
                    'version' => $version,
                    'source' => 'local',
                    'source_url' => null,
                ];
                $seen[$buildId] = true;
            }
        }

        foreach ($entry as $version => $value) {
            if ($version === 'latest' || $version === 'title') {
                continue;
            }

            $normalizedBuildId = $this->normalizeBuildId(is_string($value) ? $value : null);
            if ($normalizedBuildId === null || isset($seen[$normalizedBuildId])) {
                continue;
            }

            $items[] = [
                'build_id' => $normalizedBuildId,
                'version' => is_numeric($version) ? (int) $version : null,
                'source' => 'remote',
                'source_url' => $this->remoteCheatUrl($titleId, $normalizedBuildId),
            ];
            $seen[$normalizedBuildId] = true;
        }

        usort($items, function (array $left, array $right): int {
            $leftVersion = (int) ($left['version'] ?? -1);
            $rightVersion = (int) ($right['version'] ?? -1);

            if ($leftVersion === $rightVersion) {
                return strcmp($left['build_id'], $right['build_id']);
            }

            return $rightVersion <=> $leftVersion;
        });

        return $items;
    }

    private function rankFallbackCandidatesForRequestedBuild(array $available, array $entry, string $requestedBuildId): array
    {
        $requestedBuildId = $this->normalizeBuildId($requestedBuildId) ?? '';
        if ($requestedBuildId === '') {
            return $available;
        }

        $exact = [];
        $rest = [];
        $latest = $available[0] ?? null;

        foreach ($available as $item) {
            $candidateBuildId = (string) ($item['build_id'] ?? '');
            if ($candidateBuildId === '') {
                continue;
            }

            if ($candidateBuildId === $requestedBuildId) {
                $exact[] = $item;
                continue;
            }
            $rest[] = $item;
        }

        if ($exact !== []) {
            return array_values(array_merge($exact, $rest));
        }

        // Requested BID not found: fallback direto para o BID mais recente do titleid.
        if (is_array($latest)) {
            $latestBuildId = (string) ($latest['build_id'] ?? '');
            if ($latestBuildId !== '') {
                $remaining = array_values(array_filter(
                    $rest,
                    static fn (array $item) => (string) ($item['build_id'] ?? '') !== $latestBuildId
                ));
                return array_values(array_merge([$latest], $remaining));
            }
        }

        return $rest;
    }

    private function collectResolvableBuilds(string $titleId, array $entry): array
    {
        $available = $this->collectAvailableBuilds($titleId, $entry);
        // Keep resolve cheap: defer payload loading to the final selected candidates.
        return array_values(array_filter($available, function (array $item): bool {
            $buildId = $item['build_id'] ?? null;
            return is_string($buildId) && $buildId !== '';
        }));
    }

    private function loadCheatText(string $titleId, string $buildId): ?string
    {
        if ((bool) config('switch-cheats.prefer_ultrahand', true)) {
            $ultrahandLocalPath = $this->localUltrahandFile($titleId, $buildId);
            if ($ultrahandLocalPath !== null && File::exists($ultrahandLocalPath)) {
                $raw = (string) File::get($ultrahandLocalPath);
                $sanitized = $this->sanitizePayloadText($raw);
                if ($sanitized !== null && trim($sanitized) !== '') {
                    return $sanitized;
                }
            }

            $b2Path = $this->ultrahandB2Path($titleId, $buildId);
            if ($b2Path !== null) {
                try {
                    if (Storage::disk('b2')->exists($b2Path)) {
                        $raw = (string) Storage::disk('b2')->get($b2Path);
                        $sanitized = $this->sanitizePayloadText($raw);
                        if ($sanitized !== null && trim($sanitized) !== '') {
                            $this->persistLocalUltrahandText($titleId, $buildId, $sanitized);
                            return $sanitized;
                        }
                    }
                } catch (\Throwable) {
                    // fall through to legacy sources
                }
            }
        }

        $contentsB2Path = $this->contentsB2Path($titleId, $buildId);
        if ($contentsB2Path !== null) {
            try {
                if (Storage::disk('b2')->exists($contentsB2Path)) {
                    $raw = (string) Storage::disk('b2')->get($contentsB2Path);
                    $sanitized = $this->sanitizePayloadText($raw);
                    if ($sanitized !== null && trim($sanitized) !== '') {
                        return $sanitized;
                    }
                }
            } catch (\Throwable) {
                // fall through to legacy/local sources
            }
        }

        $localPath = $this->localCheatFile($titleId, $buildId);
        if ($localPath !== null && File::exists($localPath)) {
            $raw = (string) File::get($localPath);
            $sanitized = $this->sanitizePayloadText($raw);
            if ($sanitized !== null && trim($sanitized) !== '' && trim($raw) !== trim($sanitized)) {
                $this->persistLocalCheatText($titleId, $buildId, $sanitized);
            }

            return $sanitized;
        }

        $url = $this->remoteCheatUrl($titleId, $buildId);
        if ($url === null) {
            return null;
        }

        $cacheKey = "switch_cheats:file:{$titleId}:{$buildId}";
        $minutes = max(1, (int) config('switch-cheats.cache_minutes', 30));

        return Cache::remember($cacheKey, now()->addMinutes($minutes), function () use ($url, $titleId, $buildId) {
            $response = Http::timeout((int) config('switch-cheats.http_timeout', 30))
                ->accept('text/plain')
                ->get($url);

            if ($response->successful()) {
                $body = (string) $response->body();
                $sanitizedBody = $this->sanitizePayloadText($body);
                if ($sanitizedBody !== null && trim($sanitizedBody) !== '') {
                    $this->persistLocalCheatText($titleId, $buildId, $sanitizedBody);
                    return $sanitizedBody;
                }
            }

            $cheatSlipsCode = $this->loadCheatTextFromCheatSlips($titleId, $buildId);
            if (is_string($cheatSlipsCode) && trim($cheatSlipsCode) !== '') {
                $this->persistLocalCheatText($titleId, $buildId, $cheatSlipsCode);
                return $cheatSlipsCode;
            }

            $databaseCode = $this->loadCheatTextFromDatabase($titleId, $buildId);
            if (is_string($databaseCode) && trim($databaseCode) !== '') {
                $this->persistLocalCheatText($titleId, $buildId, $databaseCode);
                return $databaseCode;
            }

            return null;
        });
    }

    private function loadCheatTextFromCheatSlips(string $titleId, string $buildId): ?string
    {
        $baseUrl = trim((string) config('switch-cheats.cheatslips.base_url', ''));
        if ($baseUrl === '') {
            return null;
        }

        $url = rtrim($baseUrl, '/') . '/' . $titleId . '/' . strtolower($buildId);
        $request = Http::timeout((int) config('switch-cheats.http_timeout', 30))->acceptJson();
        $apiToken = $this->resolveCheatSlipsApiToken();
        if ($apiToken !== '') {
            $request = $request->withHeaders(['X-API-TOKEN' => $apiToken]);
        }

        try {
            $response = $request->get($url);
        } catch (\Throwable) {
            return null;
        }

        if (!$response->successful()) {
            return null;
        }

        $json = $response->json();
        if (!is_array($json)) {
            return null;
        }

        $cheats = collect(is_array($json['cheats'] ?? null) ? $json['cheats'] : [])
            ->filter(function ($item) use ($buildId) {
                if (!is_array($item)) {
                    return false;
                }

                $candidate = strtoupper(trim((string) ($item['buildid'] ?? '')));
                return $candidate === '' || $candidate === $buildId;
            })
            ->map(fn ($item) => trim((string) ($item['content'] ?? '')))
            ->filter(fn ($content) => $content !== '')
            ->reject(function ($content) {
                $normalized = strtolower((string) $content);
                return str_contains($normalized, 'quota exceeded for today')
                    || str_contains($normalized, 'please register and send apitoken');
            })
            ->values();

        if ($cheats->isEmpty()) {
            return null;
        }

        return $this->sanitizePayloadText($cheats->implode("\n\n") . "\n");
    }

    private function resolveCheatSlipsApiToken(): string
    {
        if ($this->cheatSlipsApiToken !== null) {
            return $this->cheatSlipsApiToken;
        }

        $directToken = trim((string) config('switch-cheats.cheatslips.api_token', ''));
        if ($directToken !== '') {
            return $this->cheatSlipsApiToken = $directToken;
        }

        $email = trim((string) config('switch-cheats.cheatslips.email', ''));
        $password = trim((string) config('switch-cheats.cheatslips.password', ''));
        $tokenUrl = trim((string) config('switch-cheats.cheatslips.token_url', 'https://www.cheatslips.com/api/v1/token'));
        if ($email === '' || $password === '' || $tokenUrl === '') {
            return $this->cheatSlipsApiToken = '';
        }

        try {
            $response = Http::timeout((int) config('switch-cheats.http_timeout', 30))
                ->acceptJson()
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($tokenUrl, [
                    'email' => $email,
                    'password' => $password,
                ]);

            if (!$response->successful()) {
                return $this->cheatSlipsApiToken = '';
            }

            $token = trim((string) data_get($response->json(), 'token', ''));
            return $this->cheatSlipsApiToken = $token;
        } catch (\Throwable) {
            return $this->cheatSlipsApiToken = '';
        }
    }

    private function loadCheatTextFromDatabase(string $titleId, string $buildId): ?string
    {
        $rows = Cheat::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->where('is_active', true)
            ->where('visibility', 'public')
            ->whereNotNull('code_snippet')
            ->orderBy('id')
            ->get(['id', 'title', 'pid', 'code_snippet']);

        if ($rows->isEmpty()) {
            return null;
        }

        $chunks = [];
        foreach ($rows as $row) {
            $candidateBuildId = $this->normalizeBuildId((string) ($row->pid ?? ''));
            if ($candidateBuildId !== $buildId) {
                continue;
            }

            $snippet = trim((string) ($row->code_snippet ?? ''));
            if ($snippet === '') {
                continue;
            }

            $chunks[] = $this->normalizeSnippetWithTitle($snippet, (string) ($row->title ?? 'Cheat'));
        }

        if ($chunks === []) {
            return null;
        }

        return $this->sanitizePayloadText(implode("\n\n", array_values(array_unique($chunks))) . "\n");
    }

    private function normalizeSnippetWithTitle(string $snippet, string $title): string
    {
        $normalized = str_replace("\r\n", "\n", str_replace("\r", "\n", $snippet));
        $lines = preg_split('/\n/', $normalized) ?: [];
        $firstNonEmpty = null;
        foreach ($lines as $line) {
            $candidate = trim((string) $line);
            if ($candidate !== '') {
                $firstNonEmpty = $candidate;
                break;
            }
        }

        if ($firstNonEmpty !== null && str_starts_with($firstNonEmpty, '[') && str_ends_with($firstNonEmpty, ']')) {
            return trim($normalized);
        }

        $safeTitle = $this->cheatTextSanitizer->sanitizeSectionTitle($title, true);
        if ($safeTitle === '') {
            $safeTitle = 'Cheat';
        }
        return '[' . $safeTitle . "]\n" . trim($normalized);
    }

    private function sanitizePayloadText(string $text): ?string
    {
        $result = $this->cheatTextSanitizer->sanitizeCheatText($text, true);
        $sanitized = trim((string) ($result['text'] ?? ''));
        if ($sanitized === '') {
            return null;
        }

        return $sanitized . "\n";
    }

    private function persistLocalCheatText(string $titleId, string $buildId, string $code): void
    {
        $payload = trim($code) . "\n";
        $b2Path = $this->contentsB2Path($titleId, $buildId);
        if ($b2Path !== null) {
            try {
                Storage::disk('b2')->put($b2Path, $payload);
            } catch (\Throwable) {
                // Keep resolver resilient; remote source can still serve this request.
            }
        }

        if (!(bool) config('switch-cheats.persist_local_cache', false)) {
            return;
        }

        $basePath = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($basePath === '') {
            return;
        }

        $path = rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . $titleId . DIRECTORY_SEPARATOR . 'cheats' . DIRECTORY_SEPARATOR . $buildId . '.txt';

        try {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $payload);
        } catch (\Throwable) {
            // Ignore local cache persistence errors.
        }
    }

    private function loadVersionsIndex(bool $allowNetwork = true): array
    {
        $cacheKey = 'switch_cheats:versions_index';
        $minutes = max(1, (int) config('switch-cheats.cache_minutes', 30));
        $cached = Cache::get($cacheKey, []);
        $cachedArray = is_array($cached) ? $cached : [];

        if (!$allowNetwork) {
            return $cachedArray;
        }

        $url = (string) config('switch-cheats.versions_url');
        if ($url === '') {
            return $cachedArray;
        }

        try {
            $response = Http::timeout((int) config('switch-cheats.http_timeout', 30))
                ->acceptJson()
                ->get($url);
        } catch (\Throwable) {
            return $cachedArray;
        }

        if (!$response->successful()) {
            return $cachedArray;
        }

        $json = $response->json();
        if (!is_array($json) || $json === []) {
            return $cachedArray;
        }

        Cache::put($cacheKey, $json, now()->addMinutes($minutes));
        return $json;
    }

    private function resolveLatestBuildId(array $entry): ?string
    {
        $latestVersion = $entry['latest'] ?? null;
        if ($latestVersion === null) {
            return null;
        }

        return $this->normalizeBuildId((string) ($entry[(string) $latestVersion] ?? $entry[(int) $latestVersion] ?? null));
    }

    private function extractDisplayTitle(string $code): string
    {
        foreach (preg_split('/\r?\n/', $code) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && str_starts_with($line, '[') && str_ends_with($line, ']')) {
                return trim($line, '[] ');
            }
        }

        return '';
    }

    private function findVersionForBuildId(array $entry, string $buildId): ?int
    {
        foreach ($entry as $version => $value) {
            if ($version === 'latest' || $version === 'title') {
                continue;
            }

            if ($this->normalizeBuildId(is_string($value) ? $value : null) === $buildId) {
                return is_numeric($version) ? (int) $version : null;
            }
        }

        return null;
    }

    private function contentsB2Path(string $titleId, string $buildId): ?string
    {
        $prefix = trim((string) config('switch-cheats.contents_b2_prefix', ''), '/');
        if ($prefix === '') {
            return null;
        }

        return $prefix . '/' . $titleId . '/cheats/' . $buildId . '.txt';
    }

    private function localCheatDir(string $titleId): ?string
    {
        $basePath = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($basePath === '') {
            return null;
        }

        $dir = rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . $titleId . DIRECTORY_SEPARATOR . 'cheats';
        return is_dir($dir) ? $dir : null;
    }

    private function localCheatFile(string $titleId, string $buildId): ?string
    {
        $dir = $this->localCheatDir($titleId);
        if ($dir === null) {
            return null;
        }

        return $dir . DIRECTORY_SEPARATOR . $buildId . '.txt';
    }

    private function localUltrahandDir(string $titleId): ?string
    {
        $basePath = trim((string) config('switch-cheats.ultrahand_local_path', ''));
        if ($basePath === '') {
            return null;
        }

        $dir = rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . $titleId;
        return is_dir($dir) ? $dir : null;
    }

    private function localUltrahandFile(string $titleId, string $buildId): ?string
    {
        $dir = $this->localUltrahandDir($titleId);
        if ($dir === null) {
            return null;
        }

        return $dir . DIRECTORY_SEPARATOR . $buildId . '.ini';
    }

    private function ultrahandB2Path(string $titleId, string $buildId): ?string
    {
        $prefix = trim((string) config('switch-cheats.ultrahand_b2_prefix', ''), '/');
        if ($prefix === '') {
            return null;
        }

        return $prefix . '/' . $titleId . '/' . $buildId . '.ini';
    }

    private function persistLocalUltrahandText(string $titleId, string $buildId, string $code): void
    {
        $basePath = trim((string) config('switch-cheats.ultrahand_local_path', ''));
        if ($basePath === '') {
            return;
        }

        $path = rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . $titleId . DIRECTORY_SEPARATOR . $buildId . '.ini';

        try {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, trim($code) . "\n");
        } catch (\Throwable) {
            // Ignore cache persistence failures.
        }
    }

    private function remoteCheatUrl(string $titleId, string $buildId): ?string
    {
        $baseUrl = trim((string) config('switch-cheats.cheats_base_url', ''));
        if ($baseUrl === '') {
            return null;
        }

        return rtrim($baseUrl, '/') . '/' . $titleId . '/' . $buildId . '.txt';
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

    private function canonicalBaseTitleId(string $titleId): ?string
    {
        $normalized = nps_normalize_titleid($titleId);
        if ($normalized === null) {
            return null;
        }

        $catalogBase = $this->resolveBaseTitleIdFromCatalog($normalized);
        if ($catalogBase !== null) {
            return $catalogBase;
        }

        $prefix = substr($normalized, 0, 13);
        $suffix = substr($normalized, -3);
        if ($prefix !== '' && preg_match('/^[0-9A-F]{13}$/', $prefix) === 1 && preg_match('/^[0-9A-F]{3}$/', $suffix) === 1) {
            $baseSuffix = strtoupper(str_pad(dechex(hexdec($suffix) & 0x7FF), 3, '0', STR_PAD_LEFT));
            $base = $prefix . $baseSuffix;
            return nps_normalize_titleid($base) ?? $normalized;
        }

        return $normalized;
    }

    private function resolveBaseTitleIdFromCatalog(string $normalizedTitleId): ?string
    {
        $cacheKey = 'switch_cheats:base_title_by_program:' . $normalizedTitleId;

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($normalizedTitleId): ?string {
            try {
                $base = Game::query()
                    ->whereRaw('UPPER(TRIM(titleid)) = ?', [$normalizedTitleId])
                    ->value('titleid');
                $base = nps_normalize_titleid((string) $base);
                if ($base !== null) {
                    return $base;
                }

                $updateBase = GameUpdate::query()
                    ->whereRaw('UPPER(TRIM(program_id)) = ?', [$normalizedTitleId])
                    ->value('base_title_id');
                $updateBase = nps_normalize_titleid((string) $updateBase);
                if ($updateBase !== null) {
                    return $updateBase;
                }

                $dlcBase = GameDlc::query()
                    ->whereRaw('UPPER(TRIM(program_id)) = ?', [$normalizedTitleId])
                    ->value('base_title_id');
                $dlcBase = nps_normalize_titleid((string) $dlcBase);
                if ($dlcBase !== null) {
                    return $dlcBase;
                }

                $asBaseInUpdates = GameUpdate::query()
                    ->whereRaw('UPPER(TRIM(base_title_id)) = ?', [$normalizedTitleId])
                    ->exists();
                if ($asBaseInUpdates) {
                    return $normalizedTitleId;
                }

                $asBaseInDlcs = GameDlc::query()
                    ->whereRaw('UPPER(TRIM(base_title_id)) = ?', [$normalizedTitleId])
                    ->exists();
                if ($asBaseInDlcs) {
                    return $normalizedTitleId;
                }
            } catch (\Throwable) {
                return null;
            }

            return null;
        });
    }

    private function cheatTargetTitleId(string $baseTitleId): string
    {
        $normalized = nps_normalize_titleid($baseTitleId) ?? '';
        if ($normalized === '') {
            return '';
        }

        $prefix = substr($normalized, 0, 13);
        $suffix = substr($normalized, -3);
        if ($prefix !== '' && preg_match('/^[0-9A-F]{13}$/', $prefix) === 1 && preg_match('/^[0-9A-F]{3}$/', $suffix) === 1) {
            $targetSuffix = strtoupper(str_pad(dechex(hexdec($suffix) | 0x800), 3, '0', STR_PAD_LEFT));
            $target = $prefix . $targetSuffix;
            return nps_normalize_titleid($target) ?? $normalized;
        }

        return $normalized;
    }
}
