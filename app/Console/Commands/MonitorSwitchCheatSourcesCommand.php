<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class MonitorSwitchCheatSourcesCommand extends Command
{
    private ?string $cheatSlipsApiToken = null;

    protected $signature = 'switch-cheats:monitor {--json : Retorna resultado em JSON}';

    protected $description = 'Monitora disponibilidade das fontes de cheats (switch-cheats-db, NXCheatCode, gbatemp e cheatslips).';

    public function handle(): int
    {
        $timeout = max(5, (int) config('switch-cheats.http_timeout', 30));

        $summary = [
            'checked_at' => now()->toDateTimeString(),
            'versions_feed' => $this->probeVersionsFeed($timeout),
            'archives' => $this->probeArchives($timeout),
            'nxcheat_release' => $this->probeNxCheatRelease($timeout),
            'gbatemp' => $this->probeGbatemp($timeout),
            'cheatslips' => $this->probeCheatSlips($timeout),
            'local_cache' => $this->probeLocalCache(),
        ];

        if ($this->option('json')) {
            $this->line(json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->line('Switch Cheats Monitor');
            $this->line('Checked at: ' . $summary['checked_at']);
            $this->line('');

            $feed = $summary['versions_feed'];
            $this->line(sprintf(
                'versions.json: %s (status=%s, titles=%s)',
                $feed['ok'] ? 'OK' : 'FAIL',
                $feed['status'] ?? '-',
                $feed['titles'] ?? '-'
            ));

            foreach ($summary['archives'] as $archive) {
                $this->line(sprintf(
                    'archive[%s]: %s (status=%s)',
                    $archive['label'],
                    $archive['ok'] ? 'OK' : 'FAIL',
                    $archive['status'] ?? '-'
                ));
            }

            $nx = $summary['nxcheat_release'];
            $this->line(sprintf(
                'NXCheatCode release: %s (tag=%s, published_at=%s)',
                $nx['ok'] ? 'OK' : 'FAIL',
                $nx['tag'] ?? '-',
                $nx['published_at'] ?? '-'
            ));

            $gbatemp = $summary['gbatemp'];
            $this->line(sprintf(
                'gbatemp cheats JSON: %s (status=%s)',
                $gbatemp['ok'] ? 'OK' : 'FAIL',
                $gbatemp['status'] ?? '-'
            ));

            $cheatSlips = $summary['cheatslips'];
            $this->line(sprintf(
                'cheatslips API: %s (status=%s)',
                $cheatSlips['ok'] ? 'OK' : 'FAIL',
                $cheatSlips['status'] ?? '-'
            ));

            $local = $summary['local_cache'];
            $this->line(sprintf(
                'local cache: titles=%d, build_files=%d, path=%s',
                $local['titles'],
                $local['build_files'],
                $local['path']
            ));
        }

        $atLeastOneArchiveOk = collect($summary['archives'])->contains(fn (array $archive) => (bool) ($archive['ok'] ?? false));
        $healthy = ($summary['versions_feed']['ok'] ?? false)
            || $atLeastOneArchiveOk
            || (($summary['gbatemp']['ok'] ?? false) === true)
            || (($summary['cheatslips']['ok'] ?? false) === true)
            || (($summary['local_cache']['titles'] ?? 0) > 0);

        return $healthy ? self::SUCCESS : self::FAILURE;
    }

    private function probeVersionsFeed(int $timeout): array
    {
        $url = trim((string) config('switch-cheats.versions_url', ''));
        if ($url === '') {
            return ['ok' => false, 'status' => 'missing_url', 'titles' => 0, 'url' => null];
        }

        try {
            $response = Http::timeout($timeout)->acceptJson()->get($url);
            $json = $response->successful() ? $response->json() : null;

            return [
                'ok' => $response->successful() && is_array($json),
                'status' => $response->status(),
                'titles' => is_array($json) ? count($json) : 0,
                'url' => $url,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'status' => 'connection_error', 'titles' => 0, 'url' => $url];
        }
    }

    private function probeArchives(int $timeout): array
    {
        $seedUrl = trim((string) config('switch-cheats.seed_zip_url', ''));
        $fallbacks = collect(config('switch-cheats.fallback_zip_urls', []))
            ->filter(fn ($url) => is_string($url) && trim($url) !== '')
            ->map(fn ($url) => trim($url))
            ->values();

        $targets = collect();
        if ($seedUrl !== '') {
            $targets->push(['label' => 'seed_zip_url', 'url' => $seedUrl]);
        }

        foreach ($fallbacks as $index => $url) {
            $targets->push(['label' => 'fallback_' . ($index + 1), 'url' => $url]);
        }

        return $targets->map(function (array $target) use ($timeout) {
            try {
                $response = Http::timeout($timeout)->withOptions(['allow_redirects' => true])->head($target['url']);
                $status = $response->status();

                if ($status === 405 || $status === 403) {
                    $response = Http::timeout($timeout)->withOptions(['allow_redirects' => true])->get($target['url']);
                    $status = $response->status();
                }

                return [
                    'label' => $target['label'],
                    'url' => $target['url'],
                    'ok' => $response->successful(),
                    'status' => $status,
                ];
            } catch (\Throwable $e) {
                return [
                    'label' => $target['label'],
                    'url' => $target['url'],
                    'ok' => false,
                    'status' => 'connection_error',
                ];
            }
        })->all();
    }

    private function probeNxCheatRelease(int $timeout): array
    {
        $repo = trim((string) config('switch-cheats.nxcheat.repo', 'tomvita/NXCheatCode'));

        try {
            $response = Http::withHeaders([
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => 'NPShop Switch Cheats Monitor',
            ])->timeout($timeout)->get("https://api.github.com/repos/{$repo}/releases/latest");

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'repo' => $repo,
                    'status' => $response->status(),
                    'tag' => null,
                    'published_at' => null,
                    'asset_url' => null,
                ];
            }

            $json = $response->json();
            $assets = collect(is_array($json['assets'] ?? null) ? $json['assets'] : []);
            $titlesAsset = $assets->first(function ($asset) {
                if (!is_array($asset)) {
                    return false;
                }

                return strcasecmp((string) ($asset['name'] ?? ''), 'titles.zip') === 0;
            });

            return [
                'ok' => true,
                'repo' => $repo,
                'status' => $response->status(),
                'tag' => trim((string) ($json['tag_name'] ?? '')) ?: null,
                'published_at' => trim((string) ($json['published_at'] ?? '')) ?: null,
                'asset_url' => is_array($titlesAsset) ? (trim((string) ($titlesAsset['browser_download_url'] ?? '')) ?: null) : null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'repo' => $repo,
                'status' => 'connection_error',
                'tag' => null,
                'published_at' => null,
                'asset_url' => null,
            ];
        }
    }

    private function probeGbatemp(int $timeout): array
    {
        $baseUrl = trim((string) config('switch-cheats.gbatemp.base_url', ''));
        $sampleTitleId = trim((string) config('switch-cheats.cheatslips.sample_title_id', '0100000000010000'));
        if ($baseUrl === '') {
            return ['ok' => false, 'status' => 'missing_url', 'url' => null];
        }

        $url = rtrim($baseUrl, '/') . '/' . $sampleTitleId . '.json';

        try {
            $response = Http::timeout($timeout)->acceptJson()->get($url);
            $json = $response->successful() ? $response->json() : null;
            return [
                'ok' => $response->successful() && is_array($json),
                'status' => $response->status(),
                'url' => $url,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'status' => 'connection_error', 'url' => $url];
        }
    }

    private function probeCheatSlips(int $timeout): array
    {
        $baseUrl = trim((string) config('switch-cheats.cheatslips.base_url', ''));
        $sampleTitleId = trim((string) config('switch-cheats.cheatslips.sample_title_id', '0100000000010000'));
        $sampleBuildId = trim((string) config('switch-cheats.cheatslips.sample_build_id', '3CA12DFAAF9C82DA'));

        if ($baseUrl === '') {
            return ['ok' => false, 'status' => 'missing_url', 'url' => null];
        }

        $url = rtrim($baseUrl, '/') . '/' . $sampleTitleId . '/' . strtolower($sampleBuildId);
        $request = Http::timeout($timeout)->acceptJson();
        $apiToken = $this->resolveCheatSlipsApiToken($timeout);
        if ($apiToken !== '') {
            $request = $request->withHeaders(['X-API-TOKEN' => $apiToken]);
        }

        try {
            $response = $request->get($url);
            $ok = false;
            if ($response->successful()) {
                $json = $response->json();
                $content = strtolower((string) data_get($json, 'cheats.0.content', ''));
                // Without token the endpoint is 200 but payload is placeholder.
                $ok = !str_contains($content, 'please register and send apitoken');
            }

            return [
                'ok' => $ok,
                'status' => $response->status(),
                'url' => $url,
                'token_configured' => $apiToken !== '',
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'status' => 'connection_error', 'url' => $url, 'token_configured' => $apiToken !== ''];
        }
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

    private function probeLocalCache(): array
    {
        $basePath = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($basePath === '' || !is_dir($basePath)) {
            return [
                'path' => $basePath,
                'titles' => 0,
                'build_files' => 0,
            ];
        }

        $titleDirs = collect(glob(rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . '01*') ?: [])
            ->filter(fn ($dir) => is_dir($dir))
            ->values();

        $buildFiles = $titleDirs->sum(function (string $titleDir) {
            return count(glob($titleDir . DIRECTORY_SEPARATOR . 'cheats' . DIRECTORY_SEPARATOR . '*.txt') ?: []);
        });

        return [
            'path' => $basePath,
            'titles' => $titleDirs->count(),
            'build_files' => (int) $buildFiles,
        ];
    }
}
