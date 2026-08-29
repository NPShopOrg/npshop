<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HomebrewReleaseService
{
    /**
     * @return array{version:string,download_url:string,size:int,release_date:?string,source_url:string,asset_name:string}
     */
    public function latestNroMetadata(): array
    {
        $repo = trim((string) config('homebrew.github_repo', 'NPShop/NPShopSwitch'));
        $assetName = trim((string) config('homebrew.github_asset_name', 'NPShopSwitch.nro'));

        if ($repo === '') {
            $repo = 'NPShop/NPShopSwitch';
        }
        if ($assetName === '') {
            $assetName = 'NPShopSwitch.nro';
        }

        $fallbackDownload = "https://github.com/{$repo}/releases/latest/download/{$assetName}";
        $sourceUrl = "https://github.com/{$repo}/releases/latest";

        $fallback = [
            'version' => 'latest',
            'download_url' => $fallbackDownload,
            'size' => 0,
            'release_date' => null,
            'source_url' => $sourceUrl,
            'asset_name' => $assetName,
        ];

        $cacheKey = 'homebrew:latest-nro:' . sha1($repo . '|' . $assetName);

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($repo, $assetName, $fallback, $sourceUrl) {
            try {
                $response = Http::withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'NPShop Homebrew Feed',
                ])->timeout(10)->get("https://api.github.com/repos/{$repo}/releases/latest");

                if (!$response->successful()) {
                    return $fallback;
                }

                $json = $response->json();
                $assets = collect(is_array($json['assets'] ?? null) ? $json['assets'] : []);

                $asset = $assets->first(function ($item) use ($assetName) {
                    if (!is_array($item)) {
                        return false;
                    }

                    return strcasecmp((string) ($item['name'] ?? ''), $assetName) === 0;
                });

                if (!is_array($asset)) {
                    $asset = $assets->first(function ($item) {
                        if (!is_array($item)) {
                            return false;
                        }

                        return str_ends_with(strtolower((string) ($item['name'] ?? '')), '.nro');
                    });
                }

                $tag = trim((string) ($json['tag_name'] ?? ''));
                $name = trim((string) ($json['name'] ?? ''));
                $versionCandidate = ltrim($tag !== '' ? $tag : $name, "vV \t\n\r\0\x0B");

                return [
                    'version' => $versionCandidate !== '' ? $versionCandidate : 'latest',
                    'download_url' => trim((string) ($asset['browser_download_url'] ?? '')) ?: $fallback['download_url'],
                    'size' => max(0, (int) ($asset['size'] ?? 0)),
                    'release_date' => trim((string) ($json['published_at'] ?? '')) ?: null,
                    'source_url' => trim((string) ($json['html_url'] ?? '')) ?: $sourceUrl,
                    'asset_name' => trim((string) ($asset['name'] ?? $assetName)) ?: $assetName,
                ];
            } catch (\Throwable $e) {
                Log::warning('Falha ao consultar latest release do NPShopSwitch.', [
                    'repo' => $repo,
                    'asset_name' => $assetName,
                    'error' => $e->getMessage(),
                ]);

                return $fallback;
            }
        });
    }
}
