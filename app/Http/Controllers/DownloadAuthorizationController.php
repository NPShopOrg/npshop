<?php

namespace App\Http\Controllers;

use App\Exceptions\QuotaExceededException;
use App\Services\DownloadAuthorizationService;
use App\Support\HbErrorCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DownloadAuthorizationController extends Controller
{
    public function __invoke(Request $request, DownloadAuthorizationService $authorizationService): JsonResponse
    {

        if (config('downloads.force_allow')) {
            return [
                'grant_uuid' => (string)\Str::uuid(),
                'expires_at' => now()->addMinutes(30)->toISOString(),
                'remaining_quota' => PHP_INT_MAX,
            ];
        }

        // lógica normal abaixo

        $payload = $request->validate([
            'device_id' => ['required', 'string', 'max:64'],
            'file_id' => ['required', 'string', 'max:1024'],
            'file_size_bytes' => ['required', 'integer', 'min:0'],
        ]);

        try {
            $result = $authorizationService->authorizeDownload(
                $request->user(),
                (string)$payload['device_id'],
                (string)$payload['file_id'],
                (int)$payload['file_size_bytes']
            );
        } catch (QuotaExceededException $e) {
            $code = HbErrorCatalog::normalizeCode((string) $e->getMessage());
            if ($code === 'hb_error') {
                $code = 'monthly_bandwidth_quota_exceeded';
            }

            return response()->json(HbErrorCatalog::decorate([
                'ok' => false,
                'error' => $code,
            ], 429), 429);
        }

        return response()->json([
            'grant_id' => $result['grant_uuid'],
            'expires_at' => $result['expires_at'],
            'remaining_monthly_bytes' => $result['remaining_quota'],
            'remaining_weekly_bytes' => $result['remaining_quota'],
            'remaining_total_bytes' => $result['remaining_quota'],
        ]);
    }
}
