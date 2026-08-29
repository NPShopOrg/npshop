<?php

namespace App\Jobs;

use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReconcileB2CatalogMirrorJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private string $mode = 'full'
    ) {
    }

    public function handle(): void
    {
        // DESABILITADO (11/jul/2026): a biblioteca é curada (correta por construção), então a
        // reconciliação/scan do mirror B2 é desnecessária. O scan (scanBucketBytesByPrefix) listava
        // o bucket inteiro acumulando a árvore em memória (Guzzle copyToString, psr7 Utils.php:432)
        // → estourava 256MB → matava o worker 'high' a cada ~6min → pressão de OOM (derrubou mysqld)
        // → tickets/downloads falhando em loop. Reative só se voltar a precisar de reconciliação.
        return;

        $snapshot = $this->buildSnapshot();
        Cache::put('infra:b2:reconciliation:snapshot', $snapshot, now()->addDays(2));
        Setting::set('infra_b2_reconciliation_snapshot', json_encode($snapshot, JSON_UNESCAPED_UNICODE));
    }

    /**
     * @return array<string,mixed>
     */
    private function buildSnapshot(): array
    {
        $catalogBytes = $this->catalogBytes();
        $bucket = $this->scanBucketBytesByPrefix($this->mode);
        $bucketBytes = (int) ($bucket['total_bytes'] ?? 0);
        $byPrefix = (array) ($bucket['bytes_by_prefix'] ?? []);

        $knownCatalogPrefixes = ['games', 'updates', 'dlcs'];
        $catalogPrefixBytes = 0;
        foreach ($knownCatalogPrefixes as $prefix) {
            $catalogPrefixBytes += (int) ($byPrefix[$prefix] ?? 0);
        }
        $nonCatalogBytes = max(0, $bucketBytes - $catalogPrefixBytes);

        arsort($byPrefix);
        $topPrefixes = [];
        foreach (array_slice($byPrefix, 0, 10, true) as $prefix => $bytes) {
            $topPrefixes[] = [
                'prefix' => (string) $prefix,
                'bytes' => (int) $bytes,
            ];
        }

        return [
            'generated_at' => now()->toIso8601String(),
            'mode' => $this->mode,
            'bucket_name' => trim((string) env('B2_BUCKET', env('B2_BUCKET_NAME', ''))),
            'bucket_id' => trim((string) env('B2_BUCKET_ID', '')),
            'bucket_endpoint' => trim((string) env('B2_ENDPOINT', env('B2_BUCKET_ENDPOINT', ''))),
            'catalog_bytes' => $catalogBytes,
            'bucket_total_bytes' => $bucketBytes,
            'bucket_catalog_prefix_bytes' => $catalogPrefixBytes,
            'bucket_non_catalog_bytes' => $nonCatalogBytes,
            'delta_bytes' => $bucketBytes - $catalogBytes,
            'delta_abs_bytes' => abs($bucketBytes - $catalogBytes),
            'top_prefixes' => $topPrefixes,
            'scan_status' => (bool) ($bucket['ok'] ?? false) ? 'ok' : 'failed',
            'scan_partial' => (bool) ($bucket['partial'] ?? false),
            'scan_error' => (string) ($bucket['error'] ?? ''),
        ];
    }

    private function catalogBytes(): int
    {
        $base = (int) Game::query()
            ->where('storage_provider', 'b2')
            ->selectRaw('COALESCE(SUM(COALESCE(fileSize, 0)), 0) as total')
            ->value('total');
        $updates = (int) GameUpdate::query()
            ->where('storage_provider', 'b2')
            ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(fileSize, 0) > 0 THEN fileSize ELSE COALESCE(size_bytes, 0) END), 0) as total')
            ->value('total');
        $dlcs = (int) GameDlc::query()
            ->where('storage_provider', 'b2')
            ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(fileSize, 0) > 0 THEN fileSize ELSE COALESCE(size_bytes, 0) END), 0) as total')
            ->value('total');
        return max(0, $base + $updates + $dlcs);
    }

    /**
     * @return array{ok:bool,total_bytes:int,bytes_by_prefix:array<string,int>,error?:string}
     */
    private function scanBucketBytesByPrefix(string $mode = 'full'): array
    {
        try {
            $auth = $this->authorizeB2();
            if ($auth === null) {
                return ['ok' => false, 'total_bytes' => 0, 'bytes_by_prefix' => [], 'error' => 'missing_auth'];
            }

            $bucketId = $this->resolveBucketId($auth['api_url'], $auth['token'], $auth['account_id']);
            if ($bucketId === '') {
                return ['ok' => false, 'total_bytes' => 0, 'bytes_by_prefix' => [], 'error' => 'bucket_not_found'];
            }

            $total = 0;
            $byPrefix = [];
            $next = null;
            if ($mode === 'incremental') {
                $prefixes = $this->incrementalPrefixes();
                foreach ($prefixes as $prefixFilter) {
                    $next = null;
                    do {
                        $payload = [
                            'bucketId' => $bucketId,
                            'maxFileCount' => 1000,
                            'prefix' => $prefixFilter,
                        ];
                        if (is_string($next) && $next !== '') {
                            $payload['startFileName'] = $next;
                        }
                        $resp = Http::withHeaders([
                            'Authorization' => $auth['token'],
                            'Content-Type' => 'application/json',
                            'Accept' => 'application/json',
                        ])->timeout(40)->post($auth['api_url'] . '/b2api/v2/b2_list_file_names', $payload);
                        if (!$resp->successful()) {
                            return [
                                'ok' => false,
                                'partial' => true,
                                'total_bytes' => $total,
                                'bytes_by_prefix' => $byPrefix,
                                'error' => 'list_file_names_http_' . $resp->status(),
                            ];
                        }
                        $body = $resp->json();
                        $files = (array) ($body['files'] ?? []);
                        foreach ($files as $file) {
                            if (!is_array($file)) {
                                continue;
                            }
                            $name = strtolower(trim((string) ($file['fileName'] ?? '')));
                            $bytes = (int) ($file['contentLength'] ?? 0);
                            $total += $bytes;
                            $prefix = $this->extractPrefix($name);
                            $byPrefix[$prefix] = (int) (($byPrefix[$prefix] ?? 0) + $bytes);
                        }
                        $next = $body['nextFileName'] ?? null;
                    } while (is_string($next) && $next !== '');
                }
            } else {
                do {
                    $payload = [
                        'bucketId' => $bucketId,
                        'maxFileCount' => 1000,
                    ];
                    if (is_string($next) && $next !== '') {
                        $payload['startFileName'] = $next;
                    }

                    $resp = Http::withHeaders([
                        'Authorization' => $auth['token'],
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ])->timeout(40)->post($auth['api_url'] . '/b2api/v2/b2_list_file_names', $payload);

                    if (!$resp->successful()) {
                        return [
                            'ok' => false,
                            'total_bytes' => $total,
                            'bytes_by_prefix' => $byPrefix,
                            'error' => 'list_file_names_http_' . $resp->status(),
                        ];
                    }

                    $body = $resp->json();
                    $files = (array) ($body['files'] ?? []);
                    foreach ($files as $file) {
                        if (!is_array($file)) {
                            continue;
                        }
                        $name = strtolower(trim((string) ($file['fileName'] ?? '')));
                        $bytes = (int) ($file['contentLength'] ?? 0);
                        $total += $bytes;
                        $prefix = $this->extractPrefix($name);
                        $byPrefix[$prefix] = (int) (($byPrefix[$prefix] ?? 0) + $bytes);
                    }

                    $next = $body['nextFileName'] ?? null;
                } while (is_string($next) && $next !== '');
            }

            return [
                'ok' => true,
                'partial' => $mode === 'incremental',
                'total_bytes' => max(0, $total),
                'bytes_by_prefix' => $byPrefix,
            ];
        } catch (\Throwable $e) {
            Log::warning('b2 reconciliation scan failed', ['error' => $e->getMessage()]);
            return ['ok' => false, 'total_bytes' => 0, 'bytes_by_prefix' => [], 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array{api_url:string,token:string,account_id:string}|null
     */
    private function authorizeB2(): ?array
    {
        $keyId = trim((string) env('B2_KEY_ID', ''));
        $appKey = trim((string) env('B2_APP_KEY', ''));
        if ($keyId === '' || $appKey === '') {
            return null;
        }

        $resp = Http::withHeaders([
            'Authorization' => 'Basic ' . base64_encode($keyId . ':' . $appKey),
            'Accept' => 'application/json',
        ])->timeout(20)->get('https://api.backblazeb2.com/b2api/v2/b2_authorize_account');
        if (!$resp->successful()) {
            return null;
        }

        $body = $resp->json();
        if (!is_array($body)) {
            return null;
        }

        $apiUrl = (string) ($body['apiInfo']['storageApi']['apiUrl'] ?? $body['apiUrl'] ?? '');
        $token = (string) ($body['apiInfo']['storageApi']['authorizationToken'] ?? $body['authorizationToken'] ?? '');
        $accountId = (string) ($body['accountId'] ?? '');
        if ($apiUrl === '' || $token === '' || $accountId === '') {
            return null;
        }

        return [
            'api_url' => $apiUrl,
            'token' => $token,
            'account_id' => $accountId,
        ];
    }

    private function resolveBucketId(string $apiUrl, string $token, string $accountId): string
    {
        $preferredId = trim((string) env('B2_BUCKET_ID', ''));
        if ($preferredId !== '') {
            return $preferredId;
        }
        $preferredName = trim((string) env('B2_BUCKET', env('B2_BUCKET_NAME', '')));
        if ($preferredName === '') {
            return '';
        }

        $resp = Http::withHeaders([
            'Authorization' => $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])->timeout(20)->post($apiUrl . '/b2api/v2/b2_list_buckets', [
            'accountId' => $accountId,
        ]);

        if (!$resp->successful()) {
            return '';
        }

        $buckets = (array) ($resp->json()['buckets'] ?? []);
        foreach ($buckets as $bucket) {
            if (!is_array($bucket)) {
                continue;
            }
            if (strcasecmp((string) ($bucket['bucketName'] ?? ''), $preferredName) === 0) {
                return (string) ($bucket['bucketId'] ?? '');
            }
        }
        return '';
    }

    private function extractPrefix(string $path): string
    {
        $normalized = ltrim(trim($path), '/');
        if ($normalized === '') {
            return '(root)';
        }
        $parts = explode('/', $normalized, 2);
        $prefix = trim((string) ($parts[0] ?? ''));
        return $prefix !== '' ? $prefix : '(root)';
    }

    /**
     * @return array<int,string>
     */
    private function incrementalPrefixes(): array
    {
        $raw = trim((string) env('B2_RECONCILE_INCREMENTAL_PREFIXES', 'games/,updates/,dlcs/,database backups/,site/'));
        if ($raw === '') {
            return ['games/', 'updates/', 'dlcs/'];
        }
        return collect(explode(',', $raw))
            ->map(fn (string $p) => trim($p))
            ->filter()
            ->values()
            ->all();
    }
}
