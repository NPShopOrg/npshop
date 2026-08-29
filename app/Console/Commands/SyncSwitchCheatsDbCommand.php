<?php

namespace App\Console\Commands;

use App\Models\Cheat;
use App\Models\CheatBuild;
use App\Models\Game;
use App\Models\ModuleBuild;
use App\Services\CheatTextSanitizer;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use ZipArchive;

class SyncSwitchCheatsDbCommand extends Command
{
    protected $signature = 'switch-cheats:sync
        {--title-id= : Importa apenas um TitleID}
        {--limit=0 : Limita a quantidade de titulos processados}
        {--refresh : Atualiza cheats ja importados}
        {--cleanup-missing : Desativa cheats remotos nao mais presentes no repo}';

    protected $description = 'Importa cheats do switch-cheats-db com fallback de NXCheatCode, gbatemp e cheatslips.';

    private ?bool $localArchiveReady = null;
    private ?string $cheatSlipsApiToken = null;

    public function __construct(private readonly CheatTextSanitizer $cheatTextSanitizer)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $titleIdFilter = nps_normalize_titleid((string) $this->option('title-id'));
        $limit = max(0, (int) $this->option('limit'));
        $refresh = (bool) $this->option('refresh');
        $cleanupMissing = (bool) $this->option('cleanup-missing');

        $versionsUrl = (string) config('switch-cheats.versions_url');
        $cheatsBaseUrl = rtrim((string) config('switch-cheats.cheats_base_url'), '/');
        $timeout = max(5, (int) config('switch-cheats.http_timeout', 30));

        if ($cheatsBaseUrl === '') {
            $this->error('Configuracao switch-cheats incompleta.');
            return self::FAILURE;
        }

        $entries = $this->loadEntries($versionsUrl, $titleIdFilter, $limit, $timeout);

        if ($entries->isEmpty()) {
            $this->warn('Nenhum titulo para importar.');
            return self::SUCCESS;
        }

        $systemUserId = $this->resolveSystemUserId();
        if ($systemUserId === null) {
            $this->error('Nao foi encontrado um usuario para created_by.');
            return self::FAILURE;
        }

        $processedTitles = 0;
        $importedBuilds = 0;
        $importedCheats = 0;
        $skippedBuilds = 0;
        $failedBuilds = 0;
        $activeCheatIds = [];
        $payloadCache = [];

        foreach ($entries as $titleId => $entry) {
            $processedTitles++;
            $title = $this->resolveImportTitle($titleId, $entry);
            $gameId = $this->resolveGameId($titleId);

            $buildMap = $this->buildCandidatesForTitle($titleId, $entry);

            foreach ($buildMap as $item) {
                $version = $item['version'];
                $buildId = $item['build_id'];

                if (!preg_match('/^[A-F0-9]{16}$/', $buildId)) {
                    $skippedBuilds++;
                    continue;
                }

                $buildUrl = "{$cheatsBaseUrl}/{$titleId}/{$buildId}.txt";
                $cacheKey = "{$titleId}:{$buildId}";
                if (!array_key_exists($cacheKey, $payloadCache)) {
                    $payloadCache[$cacheKey] = $this->fetchCheatPayload($titleId, $buildId, $buildUrl, $timeout);
                }

                $payload = $payloadCache[$cacheKey];
                if ($payload['code'] === null) {
                    $failedBuilds++;
                    $status = $payload['status'] ?? 404;
                    $this->warn("Falha ao baixar {$titleId}/{$buildId}.txt ({$status})");
                    continue;
                }

                $sanitizedPayload = $this->cheatTextSanitizer->sanitizeCheatText((string) $payload['code'], true);
                $code = trim((string) ($sanitizedPayload['text'] ?? ''));
                if ($code === '') {
                    $skippedBuilds++;
                    continue;
                }
                $payloadSource = trim((string) ($payload['source'] ?? 'switch-cheats-db'));
                $payloadSourceUrl = trim((string) ($payload['source_url'] ?? $buildUrl));
                if ($payloadSource === '') {
                    $payloadSource = 'switch-cheats-db';
                }
                if ($payloadSourceUrl === '') {
                    $payloadSourceUrl = $buildUrl;
                }

                DB::transaction(function () use (
                    $titleId,
                    $title,
                    $version,
                    $buildId,
                    $code,
                    $payloadSource,
                    $payloadSourceUrl,
                    $gameId,
                    $systemUserId,
                    $refresh,
                    &$importedBuilds,
                    &$importedCheats,
                    &$activeCheatIds
                ) {
                    $moduleBuild = ModuleBuild::updateOrCreate(
                        ['title_id' => $titleId, 'build_id' => $buildId],
                        [
                            'name' => $title,
                            'notes' => "Importado automaticamente de {$payloadSource}",
                            'metadata' => [
                                'source' => $payloadSource,
                                'version' => is_numeric($version) ? (int) $version : (string) $version,
                                'remote_url' => $payloadSourceUrl,
                            ],
                        ]
                    );

                    $cheat = Cheat::query()
                        ->where('titleid', $titleId)
                        ->where('created_by', $systemUserId)
                        ->where('title', $title)
                        ->first();

                    if (!$cheat) {
                        $cheat = Cheat::create([
                            'game_id' => $gameId,
                            'title' => $title,
                            'titleid' => $titleId,
                            'pid' => $buildId,
                            'category' => 'switch-cheats-db',
                            'description' => 'Importado automaticamente do switch-cheats-db.',
                            'code_snippet' => $code,
                            'metadata' => [
                                'source' => $payloadSource,
                                'latest_version' => is_numeric($version) ? (int) $version : (string) $version,
                                'latest_build_id' => $buildId,
                                'remote_url' => $payloadSourceUrl,
                            ],
                            'is_active' => true,
                            'visibility' => 'public',
                            'created_by' => $systemUserId,
                            'approved_by' => $systemUserId,
                        ]);
                        $importedCheats++;
                    } elseif ($refresh) {
                        $metadata = is_array($cheat->metadata) ? $cheat->metadata : [];
                        $metadata['source'] = $payloadSource;
                        $metadata['latest_version'] = is_numeric($version) ? (int) $version : (string) $version;
                        $metadata['latest_build_id'] = $buildId;
                        $metadata['remote_url'] = $payloadSourceUrl;

                        $cheat->fill([
                            'game_id' => $gameId ?: $cheat->game_id,
                            'title' => $title,
                            'pid' => $buildId,
                            'code_snippet' => $code,
                            'metadata' => $metadata,
                            'is_active' => true,
                        ])->save();
                    }

                    CheatBuild::updateOrCreate(
                        [
                            'cheat_id' => $cheat->id,
                            'module_build_id' => $moduleBuild->id,
                        ],
                        [
                            'build_label' => $this->formatBuildLabel($version, $buildId),
                            'compatibility_notes' => "Build {$buildId}",
                        ]
                    );

                    $activeCheatIds[] = $cheat->id;
                    $importedBuilds++;
                });
            }
        }

        if ($cleanupMissing) {
            Cheat::query()
                ->where('created_by', $systemUserId)
                ->where('category', 'switch-cheats-db')
                ->whereNotIn('id', array_unique($activeCheatIds))
                ->update(['is_active' => false]);
        }

        $this->info("Titulos processados: {$processedTitles}");
        $this->info("Builds importados/atualizados: {$importedBuilds}");
        $this->info("Cheats criados: {$importedCheats}");
        $this->info("Builds pulados: {$skippedBuilds}");
        $this->info("Builds com falha: {$failedBuilds}");

        return self::SUCCESS;
    }

    private function loadEntries(?string $versionsUrl, ?string $titleIdFilter, int $limit, int $timeout)
    {
        $remoteEntries = collect();

        if (trim((string) $versionsUrl) !== '') {
            try {
                $response = Http::timeout($timeout)->acceptJson()->get($versionsUrl);

                if ($response->successful()) {
                    $versions = $response->json();
                    if (is_array($versions)) {
                        $remoteEntries = collect($versions)
                            ->filter(fn ($entry, $titleId) => nps_normalize_titleid((string) $titleId) !== null && is_array($entry))
                            ->mapWithKeys(fn ($entry, $titleId) => [strtoupper((string) $titleId) => $entry]);
                    } else {
                        $this->warn('versions.json invalido; usando cheats locais.');
                    }
                } else {
                    $this->warn("Falha ao baixar versions.json ({$response->status()}); usando cheats locais.");
                }
            } catch (ConnectionException $e) {
                $this->warn('Falha de conexao ao baixar versions.json; usando cheats locais.');
            }
        }

        $entries = collect();

        if ($this->hasLocalContents() || $this->ensureLocalArchiveAvailable($timeout)) {
            $localEntries = $this->loadEntriesFromLocalContents();
            if ($localEntries->isNotEmpty()) {
                $entries = $localEntries->map(function (array $localEntry, string $titleId) use ($remoteEntries) {
                    return $this->mergeLocalAndRemoteEntry($localEntry, is_array($remoteEntries->get($titleId)) ? $remoteEntries->get($titleId) : []);
                });
            }
        }

        if ($entries->isEmpty()) {
            $entries = $remoteEntries;
        }

        if ($titleIdFilter) {
            $entries = $entries->only([$titleIdFilter]);
        }

        if ($limit > 0) {
            $entries = $entries->take($limit);
        }

        return $entries;
    }

    private function mergeLocalAndRemoteEntry(array $localEntry, array $remoteEntry): array
    {
        if ($remoteEntry === []) {
            return $localEntry;
        }

        $merged = $remoteEntry;
        if (trim((string) ($merged['title'] ?? '')) === '') {
            $merged['title'] = $localEntry['title'] ?? null;
        }

        return $merged;
    }

    private function buildCandidatesForTitle(string $titleId, array $entry)
    {
        $localBuildIds = $this->localBuildIds($titleId);
        if ($localBuildIds->isNotEmpty()) {
            return $localBuildIds
                ->map(fn (string $buildId) => [
                    'version' => $this->findVersionForBuildId($entry, $buildId),
                    'build_id' => $buildId,
                ])
                ->sortByDesc(fn (array $item) => is_int($item['version']) ? $item['version'] : -1)
                ->values();
        }

        return collect($entry)
            ->reject(fn ($value, $key) => in_array((string) $key, ['latest', 'title'], true))
            ->filter(fn ($buildId, $version) => is_scalar($version) && is_string($buildId))
            ->map(function ($buildId, $version) {
                return [
                    'version' => is_numeric($version) ? (int) $version : (string) $version,
                    'build_id' => strtoupper(trim((string) $buildId)),
                ];
            })
            ->filter(fn (array $item) => preg_match('/^[A-F0-9]{16}$/', $item['build_id']) === 1)
            ->sortByDesc(fn (array $item) => is_int($item['version']) ? $item['version'] : -1)
            ->unique('build_id')
            ->values();
    }

    private function fetchCheatPayload(string $titleId, string $buildId, string $buildUrl, int $timeout): array
    {
        $localPath = $this->localCheatPath($titleId, $buildId);
        if ($localPath !== null && File::exists($localPath)) {
            return [
                'code' => (string) File::get($localPath),
                'status' => 200,
                'source' => 'local-cache',
                'source_url' => $localPath,
            ];
        }

        try {
            $textResponse = Http::timeout($timeout)->accept('text/plain')->get($buildUrl);
        } catch (ConnectionException $e) {
            if ($this->ensureLocalArchiveAvailable($timeout)) {
                $localPath = $this->localCheatPath($titleId, $buildId);
                if ($localPath !== null && File::exists($localPath)) {
                    return [
                        'code' => (string) File::get($localPath),
                        'status' => 200,
                        'source' => 'local-cache',
                        'source_url' => $localPath,
                    ];
                }
            }

            $fallback = $this->fetchFallbackCommunityPayload($titleId, $buildId, $timeout);
            if ($fallback['code'] !== null) {
                return $fallback;
            }

            return ['code' => null, 'status' => 'connection_error', 'source' => null, 'source_url' => null];
        }

        if ($textResponse->successful()) {
            return [
                'code' => (string) $textResponse->body(),
                'status' => $textResponse->status(),
                'source' => 'switch-cheats-db',
                'source_url' => $buildUrl,
            ];
        }

        if ($textResponse->status() === 404 && $this->ensureLocalArchiveAvailable($timeout)) {
            $localPath = $this->localCheatPath($titleId, $buildId);
            if ($localPath !== null && File::exists($localPath)) {
                return [
                    'code' => (string) File::get($localPath),
                    'status' => 200,
                    'source' => 'local-cache',
                    'source_url' => $localPath,
                ];
            }
        }

        $fallback = $this->fetchFallbackCommunityPayload($titleId, $buildId, $timeout);
        if ($fallback['code'] !== null) {
            return $fallback;
        }

        return ['code' => null, 'status' => $textResponse->status(), 'source' => null, 'source_url' => null];
    }

    private function fetchFallbackCommunityPayload(string $titleId, string $buildId, int $timeout): array
    {
        $gbatemp = $this->fetchGbatempPayload($titleId, $buildId, $timeout);
        if ($gbatemp['code'] !== null) {
            return $gbatemp;
        }

        return $this->fetchCheatSlipsPayload($titleId, $buildId, $timeout);
    }

    private function fetchGbatempPayload(string $titleId, string $buildId, int $timeout): array
    {
        $baseUrl = trim((string) config('switch-cheats.gbatemp.base_url', ''));
        if ($baseUrl === '') {
            return ['code' => null, 'status' => 'missing_gbatemp_base_url', 'source' => null, 'source_url' => null];
        }

        $url = rtrim($baseUrl, '/') . '/' . $titleId . '.json';

        try {
            $response = Http::timeout($timeout)->acceptJson()->get($url);
        } catch (\Throwable $e) {
            return ['code' => null, 'status' => 'gbatemp_connection_error', 'source' => null, 'source_url' => $url];
        }

        if (!$response->successful()) {
            return ['code' => null, 'status' => $response->status(), 'source' => null, 'source_url' => $url];
        }

        $json = $response->json();
        if (!is_array($json)) {
            return ['code' => null, 'status' => 'invalid_json', 'source' => null, 'source_url' => $url];
        }

        $buildNode = $this->extractBuildNode($json, $buildId);
        if (!is_array($buildNode)) {
            return ['code' => null, 'status' => 'build_not_found', 'source' => null, 'source_url' => $url];
        }

        $content = collect($buildNode)
            ->filter(fn ($value) => is_string($value))
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value) => $value !== '')
            ->implode("\n");

        if (trim($content) === '') {
            return ['code' => null, 'status' => 'empty_payload', 'source' => null, 'source_url' => $url];
        }

        return [
            'code' => $content . "\n",
            'status' => 200,
            'source' => 'gbatemp',
            'source_url' => $url,
        ];
    }

    private function fetchCheatSlipsPayload(string $titleId, string $buildId, int $timeout): array
    {
        $baseUrl = trim((string) config('switch-cheats.cheatslips.base_url', ''));
        if ($baseUrl === '') {
            return ['code' => null, 'status' => 'missing_cheatslips_base_url', 'source' => null, 'source_url' => null];
        }

        $url = rtrim($baseUrl, '/') . '/' . $titleId . '/' . strtolower($buildId);
        $request = Http::timeout($timeout)->acceptJson();
        $apiToken = $this->resolveCheatSlipsApiToken($timeout);
        if ($apiToken !== '') {
            $request = $request->withHeaders(['X-API-TOKEN' => $apiToken]);
        }

        try {
            $response = $request->get($url);
        } catch (\Throwable $e) {
            return ['code' => null, 'status' => 'cheatslips_connection_error', 'source' => null, 'source_url' => $url];
        }

        if (!$response->successful()) {
            return ['code' => null, 'status' => $response->status(), 'source' => null, 'source_url' => $url];
        }

        $json = $response->json();
        if (!is_array($json)) {
            return ['code' => null, 'status' => 'invalid_json', 'source' => null, 'source_url' => $url];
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
            return ['code' => null, 'status' => 'empty_payload', 'source' => null, 'source_url' => $url];
        }

        return [
            'code' => $cheats->implode("\n\n") . "\n",
            'status' => 200,
            'source' => 'cheatslips',
            'source_url' => $url,
        ];
    }

    private function resolveCheatSlipsApiToken(int $timeout): string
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
            $response = Http::timeout($timeout)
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
        } catch (\Throwable $e) {
            return $this->cheatSlipsApiToken = '';
        }
    }

    private function extractBuildNode(array $json, string $buildId): ?array
    {
        foreach ($json as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            if (strtoupper((string) $key) === $buildId) {
                return $value;
            }
        }

        return null;
    }

    private function resolveSystemUserId(): ?int
    {
        return DB::table('users')
            ->orderBy('id')
            ->value('id');
    }

    private function localCheatPath(string $titleId, string $buildId): ?string
    {
        $basePath = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($basePath === '') {
            return null;
        }

        return rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . $titleId . DIRECTORY_SEPARATOR . 'cheats' . DIRECTORY_SEPARATOR . $buildId . '.txt';
    }

    private function ensureLocalArchiveAvailable(int $timeout): bool
    {
        if ($this->localArchiveReady !== null) {
            return $this->localArchiveReady;
        }

        $basePath = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($basePath === '') {
            return $this->localArchiveReady = false;
        }

        if ($this->hasLocalContents()) {
            return $this->localArchiveReady = true;
        }

        $tempZipPath = storage_path('app/switch-cheats-sync.zip');
        $extractPath = storage_path('app/switch-cheats-sync');

        File::ensureDirectoryExists(dirname($tempZipPath));
        File::delete($tempZipPath);
        File::deleteDirectory($extractPath);

        try {
            foreach ($this->candidateZipUrls() as $zipUrl) {
                $response = Http::timeout(max($timeout, (int) config('switch-cheats.zip_timeout', 60)))
                    ->withOptions(['allow_redirects' => true])
                    ->get($zipUrl);

                if (!$response->successful()) {
                    continue;
                }

                File::put($tempZipPath, $response->body());

                $zip = new ZipArchive();
                if ($zip->open($tempZipPath) !== true) {
                    continue;
                }

                File::ensureDirectoryExists($extractPath);
                $zip->extractTo($extractPath);
                $zip->close();

                $contentsPath = $this->detectExtractedContentsPath($extractPath);
                if ($contentsPath === null) {
                    File::deleteDirectory($extractPath);
                    continue;
                }

                File::ensureDirectoryExists(dirname($basePath));
                File::ensureDirectoryExists($basePath);
                File::copyDirectory($contentsPath, $basePath);

                $this->info("Cheats locais hidratados a partir do archive remoto: {$zipUrl}");

                return $this->localArchiveReady = true;
            }

            return $this->localArchiveReady = false;
        } finally {
            File::delete($tempZipPath);
            File::deleteDirectory($extractPath);
        }
    }

    private function hasLocalContents(): bool
    {
        $basePath = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($basePath === '') {
            return false;
        }

        return is_dir($basePath) && count(glob(rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . '01*') ?: []) > 0;
    }

    private function candidateZipUrls(): array
    {
        $seed = trim((string) config('switch-cheats.seed_zip_url', ''));
        $fallbacks = collect(config('switch-cheats.fallback_zip_urls', []))
            ->filter(fn ($url) => is_string($url) && trim($url) !== '')
            ->map(fn ($url) => trim((string) $url))
            ->values()
            ->all();

        return collect([$seed, ...$fallbacks])
            ->filter(fn ($url) => is_string($url) && trim($url) !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function detectExtractedContentsPath(string $extractPath): ?string
    {
        $candidates = [
            $extractPath . DIRECTORY_SEPARATOR . 'contents',
            $extractPath . DIRECTORY_SEPARATOR . 'titles',
            $extractPath,
        ];

        foreach ($candidates as $candidate) {
            if ($this->containsCheatTitleDirs($candidate)) {
                return $candidate;
            }
        }

        foreach (glob($extractPath . DIRECTORY_SEPARATOR . '*') ?: [] as $firstLevel) {
            if (!is_dir($firstLevel)) {
                continue;
            }

            if ($this->containsCheatTitleDirs($firstLevel)) {
                return $firstLevel;
            }
        }

        return null;
    }

    private function containsCheatTitleDirs(string $basePath): bool
    {
        if (!is_dir($basePath)) {
            return false;
        }

        foreach (glob(rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . '01*') ?: [] as $titleDir) {
            if (!is_dir($titleDir)) {
                continue;
            }

            if (!preg_match('/^[A-F0-9]{16}$/', strtoupper((string) basename($titleDir)))) {
                continue;
            }

            $cheatDir = $titleDir . DIRECTORY_SEPARATOR . 'cheats';
            if (is_dir($cheatDir) && count(glob($cheatDir . DIRECTORY_SEPARATOR . '*.txt') ?: []) > 0) {
                return true;
            }
        }

        return false;
    }

    private function loadEntriesFromLocalContents()
    {
        $basePath = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($basePath === '' || !is_dir($basePath)) {
            return collect();
        }

        $entries = collect();

        foreach (glob(rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . '01*') ?: [] as $titleDir) {
            if (!is_dir($titleDir)) {
                continue;
            }

            $titleId = strtoupper(basename($titleDir));
            if (!preg_match('/^[A-F0-9]{16}$/', $titleId)) {
                continue;
            }

            $buildIds = collect(glob($titleDir . DIRECTORY_SEPARATOR . 'cheats' . DIRECTORY_SEPARATOR . '*.txt') ?: [])
                ->map(fn (string $filePath) => strtoupper((string) pathinfo($filePath, PATHINFO_FILENAME)))
                ->filter(fn (string $buildId) => preg_match('/^[A-F0-9]{16}$/', $buildId) === 1)
                ->values();

            if ($buildIds->isEmpty()) {
                continue;
            }

            $entry = ['title' => $this->extractLocalTitle($titleDir, $titleId)];
            foreach ($buildIds as $index => $buildId) {
                $entry[(string) $index] = $buildId;
            }
            $entry['latest'] = max(0, $buildIds->count() - 1);

            $entries->put($titleId, $entry);
        }

        return $entries->sortKeys();
    }

    private function localBuildIds(string $titleId)
    {
        $titleDir = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($titleDir === '') {
            return collect();
        }

        $pattern = rtrim($titleDir, '\\/') . DIRECTORY_SEPARATOR . $titleId . DIRECTORY_SEPARATOR . 'cheats' . DIRECTORY_SEPARATOR . '*.txt';

        return collect(glob($pattern) ?: [])
            ->map(fn (string $filePath) => strtoupper((string) pathinfo($filePath, PATHINFO_FILENAME)))
            ->filter(fn (string $buildId) => preg_match('/^[A-F0-9]{16}$/', $buildId) === 1)
            ->unique()
            ->values();
    }

    private function extractLocalTitle(string $titleDir, string $fallback): string
    {
        foreach (glob($titleDir . DIRECTORY_SEPARATOR . '*.txt') ?: [] as $filePath) {
            $name = trim((string) pathinfo($filePath, PATHINFO_FILENAME));
            if ($name !== '' && !preg_match('/^[A-F0-9]{16}$/', strtoupper($name))) {
                $sanitized = $this->cheatTextSanitizer->sanitizeTitleFileLabel($name);
                if ($sanitized !== '') {
                    return $sanitized;
                }
            }
        }

        return $fallback;
    }

    private function formatBuildLabel(int|string|null $version, string $buildId): string
    {
        return is_numeric($version) ? "v{$version}" : "Build {$buildId}";
    }

    private function findVersionForBuildId(array $entry, string $buildId): int|string|null
    {
        foreach ($entry as $version => $candidateBuildId) {
            if (in_array((string) $version, ['latest', 'title'], true)) {
                continue;
            }

            $normalized = strtoupper(trim((string) $candidateBuildId));
            if ($normalized !== $buildId) {
                continue;
            }

            return is_numeric($version) ? (int) $version : (string) $version;
        }

        return null;
    }

    private function resolveImportTitle(string $titleId, array $entry): string
    {
        $localTitle = trim((string) ($entry['title'] ?? ''));
        if ($localTitle !== '') {
            return $this->cheatTextSanitizer->sanitizeSectionTitle($localTitle, true) ?: $titleId;
        }

        try {
            $resolved = Game::resolveTitleByTitleId($titleId, $titleId);
            return $this->cheatTextSanitizer->sanitizeSectionTitle((string) $resolved, true) ?: $titleId;
        } catch (QueryException $e) {
            return $titleId;
        }
    }

    private function resolveGameId(string $titleId): ?int
    {
        try {
            return Game::query()
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                
                ->value('id');
        } catch (QueryException $e) {
            return null;
        }
    }
}
