<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class LibnxEshopLookupService
{
    public function __construct(
        private readonly HttpFactory $http,
    ) {
    }

    public function search(string $query, string $region = 'BR', int $limit = 8): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $tidMatch = $this->extractTitleId($query);
        if ($tidMatch !== null) {
            $byTid = $this->lookupByTitleId($tidMatch);
            if ($byTid !== []) {
                return [$byTid];
            }
        }

        $items = $this->searchRemote($query, $region, $limit);
        if ($items !== []) {
            return $items;
        }

        return $this->searchLocalFallback($query, $region, $limit);
    }

    private function lookupByTitleId(string $titleId): array
    {
        $baseUrl = rtrim((string) config('services.libnx_eshop.base_url', 'https://api.nlib.cc'), '/');
        if ($baseUrl === '') {
            return [];
        }

        try {
            $response = $this->http
                ->timeout(20)
                ->retry(1, 250)
                ->acceptJson()
                ->get($baseUrl . '/nx/' . $titleId, [
                    'lang' => 'pt',
                    'fields' => 'name,publisher,releaseDate,icon,nsuId,id',
                ]);

            if (!$response->successful() || !is_array($response->json())) {
                return [];
            }

            $row = (array) $response->json();

            return [
                'title' => trim((string) ($row['name'] ?? '')),
                'nsuid' => trim((string) ($row['nsuId'] ?? '')),
                'titleid' => strtoupper(trim((string) ($row['id'] ?? $titleId))),
                'publisher' => trim((string) ($row['publisher'] ?? '')),
                'image' => trim((string) ($row['icon'] ?? '')),
                'url' => '',
                'release_date' => trim((string) ($row['releaseDate'] ?? '')),
                'region' => '',
                'source' => 'nlib_tid',
            ];
        } catch (\Throwable $exception) {
            Log::warning('NLib title lookup failed', [
                'titleid' => $titleId,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    private function searchRemote(string $query, string $region, int $limit): array
    {
        $template = trim((string) config('services.libnx_eshop.search_url', ''));
        if ($template === '') {
            return [];
        }

        $url = str_contains($template, '{query}')
            ? str_replace('{query}', rawurlencode($query), $template)
            : $template;

        if (!str_contains($url, '{query}')) {
            $separator = str_contains($url, '?') ? '&' : '?';
            $url .= $separator . 'q=' . rawurlencode($query);
        }

        try {
            $response = $this->http
                ->timeout(20)
                ->retry(1, 250)
                ->acceptJson()
                ->get($url, [
                    'region' => strtoupper(trim($region)) ?: 'BR',
                    'limit' => max(1, min(20, $limit)),
                ]);

            if (!$response->successful()) {
                return [];
            }

            $decoded = $response->json();
            if (!is_array($decoded)) {
                return [];
            }

            $candidateRows = $decoded['results']
                ?? $decoded['items']
                ?? $decoded['data']['results']
                ?? $decoded['data']['items']
                ?? [];

            if (!is_array($candidateRows)) {
                return [];
            }

            return collect($candidateRows)
                ->map(fn ($row) => $this->normalizeRow(is_array($row) ? $row : []))
                ->filter(fn (array $row) => $row['title'] !== '')
                ->take($limit)
                ->values()
                ->all();
        } catch (\Throwable $exception) {
            Log::warning('Libnx eShop lookup failed', [
                'query' => $query,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    private function searchLocalFallback(string $query, string $region, int $limit): array
    {
        if (!Schema::hasTable('eshop_titles')) {
            return [];
        }

        $rows = DB::table('eshop_titles')
            ->where(function ($builder) use ($query) {
                $builder->where('title', 'like', '%' . $query . '%')
                    ->orWhere('slug', 'like', '%' . str_replace(' ', '-', mb_strtolower($query)) . '%')
                    ->orWhere('nsuid', 'like', '%' . $query . '%');
            })
            ->orderByRaw(
                "CASE
                    WHEN UPPER(TRIM(COALESCE(region, ''))) = ? THEN 0
                    WHEN UPPER(TRIM(COALESCE(region, ''))) = 'BR' THEN 1
                    ELSE 2
                END",
                [strtoupper(trim($region))]
            )
            ->orderByDesc('last_synced_at')
            ->limit(max(1, min(20, $limit)))
            ->get([
                'nsuid',
                'title',
                'publishers',
                'icon_url',
                'product_url',
                'release_date',
                'region',
            ]);

        return collect($rows)
            ->map(function ($row) {
                return [
                    'title' => trim((string) ($row->title ?? '')),
                    'nsuid' => trim((string) ($row->nsuid ?? '')),
                    'titleid' => '',
                    'publisher' => trim((string) ($row->publishers ?? '')),
                    'image' => trim((string) ($row->icon_url ?? '')),
                    'url' => trim((string) ($row->product_url ?? '')),
                    'release_date' => trim((string) ($row->release_date ?? '')),
                    'region' => strtoupper(trim((string) ($row->region ?? ''))),
                    'source' => 'local_cache',
                ];
            })
            ->filter(fn (array $row) => $row['title'] !== '')
            ->values()
            ->all();
    }

    private function normalizeRow(array $row): array
    {
        $title = trim((string) ($row['title'] ?? $row['name'] ?? ''));

        return [
            'title' => $title,
            'nsuid' => trim((string) ($row['nsuid'] ?? $row['id'] ?? '')),
            'titleid' => strtoupper(trim((string) ($row['titleid'] ?? $row['title_id'] ?? ''))),
            'publisher' => trim((string) ($row['publisher'] ?? $row['publishers'] ?? '')),
            'image' => trim((string) ($row['image'] ?? $row['icon'] ?? $row['cover_url'] ?? '')),
            'url' => trim((string) ($row['url'] ?? $row['product_url'] ?? '')),
            'release_date' => trim((string) ($row['release_date'] ?? $row['released_at'] ?? '')),
            'region' => strtoupper(trim((string) ($row['region'] ?? ''))),
            'source' => 'libnx_api',
        ];
    }

    private function extractTitleId(string $query): ?string
    {
        if (preg_match('/([A-F0-9]{16})/i', strtoupper(trim($query)), $matches)) {
            return strtoupper(trim((string) ($matches[1] ?? '')));
        }

        return null;
    }
}
