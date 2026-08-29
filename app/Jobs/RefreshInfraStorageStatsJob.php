<?php

namespace App\Jobs;

use App\Models\DownloadGrant;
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
use Throwable;

class RefreshInfraStorageStatsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(): void
    {
        // DESABILITADO (11/jul/2026): mesma causa do ReconcileB2CatalogMirrorJob — este job faz
        // b2_list_file_names paginado acumulando TODOS os objetos do bucket (100k+) em memória →
        // estoura 256MB no worker 'high' → OOM → downloads falhando. Stats de infra é dispensável
        // (biblioteca curada). Reative se voltar a precisar de métricas de storage.
        return;

        $b2 = $this->buildB2Stats();

        $snapshot = [
            'generated_at' => now()->toIso8601String(),
            'month_key' => now()->format('Y-m'),
            'b2' => $b2,
        ];

        Cache::put('infra:storage:stats:snapshot', $snapshot, now()->addHours(12));
        Setting::set('infra_storage_stats_snapshot', json_encode($snapshot, JSON_UNESCAPED_UNICODE));
    }

    /**
     * @return array<string,mixed>
     */
    private function buildB2Stats(): array
    {
        $usdToBrl = (float) env('B2_USD_TO_BRL', env('INFRA_USD_BRL', 5.15));
        $storageUsdPerGb = (float) env('B2_STORAGE_USD_PER_GB_MONTH', 0.006);
        $egressUsdPerGb = (float) env('B2_EGRESS_USD_PER_GB', 0.01);
        $referenceMonthlyUsd = max(0.0, (float) (Setting::get('b2_monthly_estimated_usd', env('B2_MONTHLY_ESTIMATED_USD', 90))));
        $bytesPerGb = 1024 ** 3;
        $bucketName = trim((string) env('B2_BUCKET', env('B2_BUCKET_NAME', '')));
        $bucketId = trim((string) env('B2_BUCKET_ID', ''));
        $bucketEndpoint = trim((string) env('B2_ENDPOINT', env('B2_BUCKET_ENDPOINT', '')));
        $bucketType = null;
        $storageBytes = 0;
        $currentFiles = 0;
        $source = 'catalog_fallback';

        if ((bool) env('B2_LIVE_BUCKET_SCAN_ENABLED', false)) {
            try {
                $live = $this->fetchB2LiveBucketStats($bucketName, $bucketId);
                if (is_array($live)) {
                    $storageBytes = (int) ($live['storage_bytes'] ?? 0);
                    $currentFiles = (int) ($live['current_files'] ?? 0);
                    $bucketId = (string) ($live['bucket_id'] ?? $bucketId);
                    $bucketName = (string) ($live['bucket_name'] ?? $bucketName);
                    $bucketType = (string) ($live['bucket_type'] ?? '');
                    $source = 'b2_live_api';
                }
            } catch (Throwable $e) {
                Log::warning('infra storage snapshot: b2 live stats failed', ['error' => $e->getMessage()]);
            }
        }

        if ($storageBytes <= 0) {
            $baseStorageBytes = (int) Game::query()
                ->where('storage_provider', 'b2')
                ->selectRaw('COALESCE(SUM(COALESCE(fileSize, 0)), 0) as total')
                ->value('total');
            $updateStorageBytes = (int) GameUpdate::query()
                ->where('storage_provider', 'b2')
                ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(fileSize, 0) > 0 THEN fileSize ELSE COALESCE(size_bytes, 0) END), 0) as total')
                ->value('total');
            $dlcStorageBytes = (int) GameDlc::query()
                ->where('storage_provider', 'b2')
                ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(fileSize, 0) > 0 THEN fileSize ELSE COALESCE(size_bytes, 0) END), 0) as total')
                ->value('total');

            $storageBytes = max(0, $baseStorageBytes + $updateStorageBytes + $dlcStorageBytes);
        }

        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();
        $egressBytesMonth = (int) DownloadGrant::query()
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->where(function ($q) {
                $q->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('games')
                        ->whereColumn('games.url', 'download_grants.file_id')
                        ->where('games.storage_provider', 'b2');
                })->orWhereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('game_updates')
                        ->whereColumn('game_updates.url', 'download_grants.file_id')
                        ->where('game_updates.storage_provider', 'b2');
                })->orWhereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('game_dlcs')
                        ->whereColumn('game_dlcs.url', 'download_grants.file_id')
                        ->where('game_dlcs.storage_provider', 'b2');
                });
            })
            ->sum('bytes_accounted');

        $storageUsd = round(($storageBytes / $bytesPerGb) * $storageUsdPerGb, 4);
        $egressUsd = round(($egressBytesMonth / $bytesPerGb) * $egressUsdPerGb, 4);

        $thresholdMultiplier = 1.5;
        $thresholdBytes = (int) floor($storageBytes * $thresholdMultiplier);
        $forceCdn = $storageBytes > 0 && $egressBytesMonth >= $thresholdBytes;

        return [
            'generated_at' => now()->toIso8601String(),
            'source' => $source,
            'bucket_name' => $bucketName,
            'bucket_id' => $bucketId,
            'bucket_endpoint' => $bucketEndpoint,
            'bucket_type' => $bucketType,
            'current_files' => $currentFiles,
            'storage_bytes' => $storageBytes,
            'egress_bytes_month' => max(0, $egressBytesMonth),
            'egress_threshold_multiplier' => $thresholdMultiplier,
            'egress_threshold_bytes' => max(0, $thresholdBytes),
            'force_cdn' => $forceCdn,
            'costs' => [
                'storage_usd' => round($storageUsd, 2),
                'storage_brl' => round($storageUsd * $usdToBrl, 2),
                'egress_usd' => round($egressUsd, 2),
                'egress_brl' => round($egressUsd * $usdToBrl, 2),
            ],
            'fx_brl_per_usd' => $usdToBrl,
            'rates' => [
                'storage_usd_per_gb_month' => $storageUsdPerGb,
                'egress_usd_per_gb' => $egressUsdPerGb,
            ],
            'reference_monthly_usd' => round($referenceMonthlyUsd, 2),
            'reference_monthly_brl' => round($referenceMonthlyUsd * $usdToBrl, 2),
            'month_key' => now()->format('Y-m'),
            'estimated' => true,
            'egress_mode' => 'grants_sample',
        ];
    }

    /**
     * @return array{storage_bytes:int,current_files:int,bucket_id:string,bucket_name:string,bucket_type:string}|null
     */
    private function fetchB2LiveBucketStats(string $bucketName, string $bucketId): ?array
    {
        $keyId = trim((string) env('B2_KEY_ID', ''));
        $appKey = trim((string) env('B2_APP_KEY', ''));
        if ($keyId === '' || $appKey === '') {
            return null;
        }

        $auth = Http::withHeaders([
            'Authorization' => 'Basic ' . base64_encode($keyId . ':' . $appKey),
            'Accept' => 'application/json',
        ])->timeout(20)->get('https://api.backblazeb2.com/b2api/v2/b2_authorize_account');
        if (!$auth->successful()) {
            throw new \RuntimeException('B2 authorize failed with HTTP ' . $auth->status());
        }

        $authBody = $auth->json();
        if (!is_array($authBody)) {
            throw new \RuntimeException('Invalid B2 authorize payload');
        }

        $apiUrl = (string) (($authBody['apiInfo']['storageApi']['apiUrl'] ?? $authBody['apiUrl'] ?? ''));
        $token = (string) (($authBody['apiInfo']['storageApi']['authorizationToken'] ?? $authBody['authorizationToken'] ?? ''));
        $accountId = (string) ($authBody['accountId'] ?? '');
        if ($apiUrl === '' || $token === '' || $accountId === '') {
            throw new \RuntimeException('Missing B2 auth fields');
        }

        $listBuckets = Http::withHeaders([
            'Authorization' => $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])->timeout(20)->post($apiUrl . '/b2api/v2/b2_list_buckets', [
            'accountId' => $accountId,
        ]);
        if (!$listBuckets->successful()) {
            throw new \RuntimeException('B2 list buckets failed with HTTP ' . $listBuckets->status());
        }

        $bucketRows = (array) ($listBuckets->json()['buckets'] ?? []);
        $selected = null;
        foreach ($bucketRows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if ($bucketId !== '' && (string) ($row['bucketId'] ?? '') === $bucketId) {
                $selected = $row;
                break;
            }
            if ($bucketName !== '' && strcasecmp((string) ($row['bucketName'] ?? ''), $bucketName) === 0) {
                $selected = $row;
                break;
            }
        }
        if (!is_array($selected)) {
            return null;
        }

        $selectedBucketId = (string) ($selected['bucketId'] ?? '');
        if ($selectedBucketId === '') {
            return null;
        }

        $storageBytes = 0;
        $currentFiles = 0;
        $startFileName = null;

        do {
            $payload = [
                'bucketId' => $selectedBucketId,
                'maxFileCount' => 1000,
            ];
            if (is_string($startFileName) && $startFileName !== '') {
                $payload['startFileName'] = $startFileName;
            }

            $resp = Http::withHeaders([
                'Authorization' => $token,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(40)->post($apiUrl . '/b2api/v2/b2_list_file_names', $payload);

            if (!$resp->successful()) {
                throw new \RuntimeException('B2 list file names failed with HTTP ' . $resp->status());
            }

            $body = $resp->json();
            $files = (array) ($body['files'] ?? []);
            foreach ($files as $file) {
                if (!is_array($file)) {
                    continue;
                }
                $storageBytes += (int) ($file['contentLength'] ?? 0);
                $currentFiles++;
            }

            $startFileName = $body['nextFileName'] ?? null;
        } while (is_string($startFileName) && $startFileName !== '');

        return [
            'storage_bytes' => max(0, (int) $storageBytes),
            'current_files' => max(0, (int) $currentFiles),
            'bucket_id' => $selectedBucketId,
            'bucket_name' => (string) ($selected['bucketName'] ?? ''),
            'bucket_type' => (string) ($selected['bucketType'] ?? ''),
        ];
    }
}
