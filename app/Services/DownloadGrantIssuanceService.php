<?php

namespace App\Services;

use App\Models\DownloadGrantIssue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DownloadGrantIssuanceService
{
    public function record(
        string $grantUuid,
        int $userId,
        string $fileId,
        string $issuedUrl,
        string $deviceId,
        ?string $clientIp,
        ?string $userAgent,
        ?Carbon $expiresAt = null
    ): void {
        if (!Str::isUuid($grantUuid) || trim($issuedUrl) === '') {
            return;
        }

        try {
            $path = (string) parse_url($issuedUrl, PHP_URL_PATH);
            $path = rawurldecode($path);
            $path = str_replace('\\', '/', $path);
            $path = preg_replace('#/+#', '/', $path) ?? $path;
            $path = ltrim(trim($path), '/');

            DownloadGrantIssue::create([
                'grant_uuid' => $grantUuid,
                'user_id' => $userId,
                'file_id' => mb_substr(trim($fileId), 0, 1024),
                'cdn_path' => mb_substr($path, 0, 1024),
                'url_sha256' => hash('sha256', $issuedUrl),
                'device_id' => mb_substr(trim($deviceId), 0, 64),
                'client_ip' => mb_substr(trim((string) $clientIp), 0, 45),
                'user_agent' => mb_substr(trim((string) $userAgent), 0, 512),
                'issued_at' => now(),
                'expires_at' => $expiresAt,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to persist download grant issuance trace.', [
                'grant_uuid' => $grantUuid,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
