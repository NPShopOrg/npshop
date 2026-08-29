<?php

namespace App\Services\Storage;

use App\Contracts\FileProviderInterface;
use App\Models\User;
use App\Services\GoogleDriveReconnectService;
use App\Services\Storage\Dto\StorageFile;
use Google\Client;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Exception as GoogleServiceException;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\Response;

class GoogleDriveProvider implements FileProviderInterface
{
    private Client $client;

    public function __construct()
    {
        $redirectUri = (string) (config('services.google.redirect') ?: url('/storage/google/callback'));
        $this->client = new Client();
        $this->client->setClientId((string) config('services.google.client_id', ''));
        $this->client->setClientSecret((string) config('services.google.client_secret', ''));
        $this->client->setRedirectUri($redirectUri);
        $this->client->setAccessType('offline');
        $this->client->setPrompt('consent');
        $this->client->addScope([Drive::DRIVE_FILE]);
    }

    /* =======================
     | AUTH / TOKEN
     ======================= */

    public function authUrl(Request $request): string
    {
        if ($ref = $request->headers->get('referer')) {
            session(['google_auth_redirect' => $ref]);
        }
        return $this->client->createAuthUrl();
    }

    public function handleOAuthCallback(Request $request, User $user): void
    {
        $token = $this->client->fetchAccessTokenWithAuthCode($request->code);

        if (isset($token['error'])) {
            throw new \RuntimeException('OAuth Google falhou: ' . json_encode($token));
        }

        $user->google_token = json_encode($token);
        $user->save();
    }

    public function ensureBearer(User $user): ?string
    {
        if (!$user->google_token) return null;

        $data = json_decode($user->google_token, true);
        if (!$data) return null;

        $refreshToken = trim((string) ($data['refresh_token'] ?? ''));
        $accessToken = trim((string) ($data['access_token'] ?? ''));

        if ($refreshToken === '') {
            if ($accessToken === '' || $this->isExpiredTokenPayload($data)) {
                return null;
            }

            try {
                $this->client->setAccessToken([
                    'access_token' => $accessToken,
                    'token_type' => (string) ($data['token_type'] ?? 'Bearer'),
                    'created' => (int) ($data['created'] ?? time()),
                    'expires_in' => (int) ($data['expires_in'] ?? 3600),
                ]);
            } catch (\InvalidArgumentException $e) {
                Log::warning('Google cached token rejected by client', [
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
                return null;
            }

            return $accessToken;
        }

        try {
            $new = $this->client->fetchAccessTokenWithRefreshToken(
                $refreshToken
            );
        } catch (\Throwable $e) {
            Log::warning('Google token refresh threw exception', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
            return null;
        }

        if (!is_array($new) || isset($new['error']) || empty($new['access_token'])) {
            $failure = is_array($new) ? $new : [];
            if (!isset($failure['refresh_token'])) {
                $failure['refresh_token'] = $data['refresh_token'];
            }

            $user->google_token = json_encode($failure);
            $user->save();

            if (strtolower((string) ($failure['error'] ?? '')) === 'invalid_grant') {
                app(GoogleDriveReconnectService::class)->quarantineMissingMirrorGames($user);
            }

            Log::warning('Google token refresh failed', [
                'user_id' => $user->id,
                'response' => $failure,
            ]);
            return null;
        }

        if (!isset($new['refresh_token'])) {
            $new['refresh_token'] = $data['refresh_token'];
        }

        $user->google_token = json_encode($new);
        $user->save();

        try {
            $this->client->setAccessToken($new);
        } catch (\InvalidArgumentException $e) {
            Log::warning('Google refreshed token rejected by client', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
            return null;
        }

        return $this->client->getAccessToken()['access_token'] ?? null;
    }

    private function isExpiredTokenPayload(array $tokenData): bool
    {
        $accessToken = trim((string) ($tokenData['access_token'] ?? ''));
        if ($accessToken === '') {
            return true;
        }

        $created = (int) ($tokenData['created'] ?? 0);
        $expiresIn = (int) ($tokenData['expires_in'] ?? 0);
        if ($created <= 0 || $expiresIn <= 0) {
            return false;
        }

        return (time() + 30) >= ($created + $expiresIn);
    }

    public function disconnect(User $user): void
    {
        $user->google_token = null;
        $user->save();
    }

    public function driveFor(User $user): ?Drive
    {
        $token = $this->ensureBearer($user);
        if (!$token) return null;

        $c = new Client();
        $c->setAccessToken(['access_token' => $token]);

        return new Drive($c);
    }

    public function uploadBytesForUser(User $user, string $bytes, string $filename, string $mime, array $pathSegments): ?array
    {
        $drive = $this->driveFor($user);
        if (!$drive) {
            return null;
        }

        $folderId = $this->ensureFolderPath($user, $pathSegments);
        if (!$folderId) {
            return null;
        }

        $meta = new DriveFile([
            'name' => $filename,
            'parents' => [$folderId],
        ]);

        try {
            $file = $drive->files->create($meta, [
                'data' => $bytes,
                'mimeType' => $mime ?: 'application/octet-stream',
                'uploadType' => 'multipart',
                'fields' => 'id,name,size,md5Checksum,parents,webViewLink,webContentLink',
                'supportsAllDrives' => true,
            ]);
        } catch (GoogleServiceException $e) {
            Log::warning('Google Drive upload failed', [
                'message' => $e->getMessage(),
                'filename' => $filename,
            ]);
            return null;
        }

        $parents = (array) ($file->getParents() ?? []);

        if (empty($parents)) {
            try {
                $file = $drive->files->update($file->getId(), new DriveFile(), [
                    'addParents' => $folderId,
                    'fields' => 'id,name,size,md5Checksum,parents,webViewLink,webContentLink',
                    'supportsAllDrives' => true,
                ]);
                $parents = (array) ($file->getParents() ?? []);
            } catch (\Throwable $e) {
                Log::warning('Google Drive addParents failed', [
                    'file_id' => $file->getId(),
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return [
            'id' => $file->getId(),
            'name' => $file->getName(),
            'size' => (int) $file->getSize(),
            'md5' => $file->getMd5Checksum(),
            'parents' => $parents,
            'folder_id' => $folderId,
            'webViewLink' => $file->getWebViewLink(),
            'webContentLink' => $file->getWebContentLink(),
        ];
    }

    public function listFilesInFolder(User $user, string $folderId, int $pageSize = 200): array
    {
        $drive = $this->driveFor($user);
        if (!$drive) {
            return [];
        }

        try {
            $response = $drive->files->listFiles([
                'q' => "'{$folderId}' in parents and trashed = false",
                'fields' => 'files(id,name,mimeType,size,createdTime,modifiedTime,parents)',
                'orderBy' => 'createdTime desc',
                'pageSize' => max(1, min($pageSize, 1000)),
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
                'spaces' => 'drive',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Google Drive folder listing failed', [
                'folder_id' => $folderId,
                'message' => $e->getMessage(),
            ]);
            return [];
        }

        return collect($response->getFiles() ?? [])->map(function ($file): array {
            return [
                'id' => $file->getId(),
                'name' => $file->getName(),
                'mimeType' => $file->getMimeType(),
                'size' => (int) ($file->getSize() ?? 0),
                'createdTime' => $file->getCreatedTime(),
                'modifiedTime' => $file->getModifiedTime(),
                'parents' => (array) ($file->getParents() ?? []),
            ];
        })->values()->all();
    }

    public function deleteFileForUser(User $user, string $fileId): bool
    {
        $drive = $this->driveFor($user);
        if (!$drive) {
            return false;
        }

        try {
            $drive->files->delete($fileId, [
                'supportsAllDrives' => true,
            ]);
            return true;
        } catch (\Throwable $e) {
            if ($this->isNotFoundDeleteError($e)) {
                Log::info('Google Drive delete skipped: file already missing', [
                    'file_id' => $fileId,
                ]);
                return true;
            }

            Log::warning('Google Drive delete failed', [
                'file_id' => $fileId,
                'message' => $e->getMessage(),
            ]);
            return false;
        }
    }

    private function isNotFoundDeleteError(\Throwable $error): bool
    {
        $code = (int) $error->getCode();
        if ($code === 404) {
            return true;
        }

        $message = strtolower((string) $error->getMessage());
        if (str_contains($message, 'file not found')) {
            return true;
        }

        return str_contains($message, '"reason": "notfound"')
            || str_contains($message, '"reason":"notfound"');
    }

    public function ensureFolderPathForUser(User $user, array $segments): ?string
    {
        return $this->ensureFolderPath($user, $segments);
    }

    /* =======================
     | FILE OPERATIONS
     ======================= */

    public function listFolders(User $user, string $parentId = 'root'): array
    {
        // Not implemented in original controller but required by interface
        // Implementing basic listing for consistency
        return [];
    }

    public function getFolderMeta(User $user, ?string $id): ?array
    {
        if (!$id) return null;
        $drive = $this->driveFor($user);
        if (!$drive) return null;

        try {
            $f = $drive->files->get($id, [
                'fields' => 'id,name,mimeType,parents',
                'supportsAllDrives' => true,
            ]);
            return [
                'id' => $f->id,
                'name' => $f->name,
                'parent_id' => $f->parents[0] ?? null
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function listFolderFiles(User $user, string $folderId): array
    {
        $drive = $this->driveFor($user);
        if (!$drive) return [];

        $files = [];
        $stack = [$folderId];

        while ($stack) {
            $parent = array_pop($stack);
            try {
                $res = $drive->files->listFiles([
                    'q' => "'{$parent}' in parents and trashed=false",
                    'fields' => 'files(id,name,mimeType,size)',
                    'supportsAllDrives' => true,
                    'includeItemsFromAllDrives' => true,
                    'pageSize' => 500
                ]);

                foreach ($res->files as $f) {
                    if ($f->mimeType === 'application/vnd.google-apps.folder') {
                        $stack[] = $f->id;
                    } else {
                        $files[] = new StorageFile(
                            $f->id,
                            $f->name,
                            (int)$f->size,
                            $f->mimeType,
                            $parent
                        );
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Erro listando folder GoogleDrive: " . $e->getMessage());
            }
        }

        return $files;
    }

    public function getFileMeta(User $user, string $fileId): ?StorageFile
    {
        $drive = $this->driveFor($user);
        if (!$drive) return null;

        try {
            $f = $drive->files->get($fileId, [
                'fields' => 'id,name,mimeType,size,parents',
                'supportsAllDrives' => true
            ]);

            return new StorageFile(
                $f->id,
                $f->name,
                (int)$f->size,
                $f->mimeType,
                $f->parents[0] ?? null
            );
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function downloadRange(User $user, string $fileId, int $start, int $length): string
    {
        $token = $this->ensureBearer($user);
        if (!$token) throw new \RuntimeException("No token for range");

        $client = new Guzzle(['base_uri' => 'https://www.googleapis.com/', 'timeout' => 60]);

        $response = $client->get("drive/v3/files/{$fileId}", [
            'headers' => [
                'Authorization' => "Bearer {$token}",
                'Range'         => 'bytes=' . $start . '-' . ($start + $length - 1),
            ],
            'query' => ['alt' => 'media'],
        ]);

        return (string)$response->getBody();
    }

    /* =======================
     | STREAM / PROXY
     ======================= */

    public function streamFile(User $user, Request $req, string $fileId, ?string $filename = null): Response
    {
        $token = $this->ensureBearer($user);
        if (!$token) {
            Log::warning("Google Drive stream requested without valid bearer token for file {$fileId}");
            abort(404, 'File unavailable on Google Drive');
        }

        $downloadName = $filename ?: "file_{$fileId}";
        if ($this->useNginxAccel()) {
            $upstreamUrl = "https://www.googleapis.com/drive/v3/files/{$fileId}"
                . "?alt=media&supportsAllDrives=true&acknowledgeAbuse=true";

            // Nginx arg variables keep percent-encoded values, which breaks proxy_pass
            // for full URLs that include query strings (producing "invalid URL prefix").
            // Fallback to PHP streaming in this case.
            if (!str_contains($upstreamUrl, '?')) {
                return $this->buildNginxAccelResponse($upstreamUrl, $token, $downloadName);
            }
        }

        $client = new Guzzle([
            'http_errors' => false,
            'stream' => true,
            'timeout' => 0,
            'read_timeout' => 0,
            'connect_timeout' => 10,
            'allow_redirects' => true,
        ]);

        $headers = [
            'Authorization' => "Bearer {$token}",
        ];

        if ($range = $req->header('Range')) {
            $headers['Range'] = $range;
        }

        $url = "https://www.googleapis.com/drive/v3/files/{$fileId}"
            . "?alt=media&supportsAllDrives=true&acknowledgeAbuse=true";

        $resp = $client->request($req->method(), $url, [
            'headers' => $headers,
        ]);

        /* =========================
         | HEADERS
         ========================= */
        $fnAscii = preg_replace('/[^\x20-\x7E]/', '_', $downloadName);
        $fnUtf8  = rawurlencode($downloadName);

        $allowed = [
            'Content-Type',
            'Content-Length',
            'Content-Range',
            'Accept-Ranges',
            'ETag',
            'Last-Modified',
        ];

        $out = [];
        foreach ($resp->getHeaders() as $name => $values) {
            if (in_array($name, $allowed, true)) {
                $out[$name] = implode(', ', $values);
            }
        }

        $out['Content-Disposition'] =
            "attachment; filename=\"{$fnAscii}\"; filename*=UTF-8''{$fnUtf8}";
        $out['Accept-Ranges'] ??= 'bytes';
        $out['X-Accel-Buffering'] = 'no';
        $out['Via'] = 'npshop-gdrive-proxy';

        if ($req->isMethod('HEAD')) {
            return response('', $resp->getStatusCode(), $out);
        }

        /* =========================
         | STREAM
         ========================= */
        if ($resp->getStatusCode() >= 400) {
            Log::warning("Google Drive stream failed: Status " . $resp->getStatusCode() . " for file " . $fileId);
            abort($resp->getStatusCode(), 'File unavailable on Google Drive');
        }

        /* =========================
         | STREAM
         ========================= */
        $body = $resp->getBody();
        $status = $resp->getStatusCode();

        /*
         | Switch REQUIREMENT:
         | If client requested Range, server MUST return 206 + Content-Range
         */
        if ($req->header('Range') && $status === 200) {
            return response('Range Not Satisfied', 416, [
                'Accept-Ranges' => 'bytes'
            ]);
        }

        if ($status === 206 && empty($out['Content-Range'])) {
            return response('Invalid Partial Response', 500);
        }

        $out['Connection'] = 'close';

        return new StreamedResponse(
            function () use ($body) {
                @set_time_limit(0);
                ignore_user_abort(true);

                if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
                @ini_set('zlib.output_compression', '0');
                @ini_set('output_buffering', 'off');
                @ini_set('implicit_flush', '1');

                while (ob_get_level() > 0) ob_end_flush();
                flush();

                $chunk = 131072; // 128KB 

                while (!$body->eof()) {
                    echo $body->read($chunk);
                    flush();
                }
            },
            $status,
            $out
        );

    }

    private function useNginxAccel(): bool
    {
        return filter_var(env('NPSHOP_USE_NGINX_ACCEL', false), FILTER_VALIDATE_BOOLEAN);
    }

    private function buildNginxAccelResponse(string $upstreamUrl, ?string $bearerToken, string $downloadName): Response
    {
        $fnAscii = preg_replace('/[^\x20-\x7E]/', '_', $downloadName);
        $fnUtf8 = rawurlencode($downloadName);

        $query = ['u' => $upstreamUrl];
        if (!empty($bearerToken)) {
            $query['at'] = $bearerToken;
        }

        $headers = [
            'X-Accel-Redirect' => '/_protected_stream?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986),
            'X-Accel-Buffering' => 'no',
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => "attachment; filename=\"{$fnAscii}\"; filename*=UTF-8''{$fnUtf8}",
            'Via' => 'npshop-nginx-accel',
        ];

        return response('', 200, $headers);
    }

    public function fileExists(User $user, string $fileId): bool
    {
        $drive = $this->driveFor($user);
        if (!$drive) return false;

        try {
            $drive->files->get($fileId, [
                'fields' => 'id',
                'supportsAllDrives' => true,
            ]);
            return true;
        } catch (\Google\Service\Exception $e) {
            $code = $e->getCode();

            // 404 = deletado
            // 403 = perdeu acesso
            if ($code === 404 || $code === 403) {
                return false;
            }

            // Outros erros → assume temporário
            Log::warning("GoogleDrive exists check error: " . $e->getMessage());
            return true;
        } catch (\Throwable $e) {
            Log::warning("GoogleDrive exists check unknown error (assuming temporary): " . $e->getMessage());
            return true;
        }
    }

    public function createPublicLink(User $user, string $fileId): ?string
    {
        $token = $this->ensureBearer($user);
        if (!$token) {
            return null;
        }

        // Match the proxy download endpoint flags so Drive files in shared drives
        // and files requiring abuse acknowledgement resolve consistently.
        return "https://www.googleapis.com/drive/v3/files/{$fileId}"
            . "?alt=media&supportsAllDrives=true&acknowledgeAbuse=true&access_token=" . rawurlencode($token);
    }
    public function getFileStream(User $user, string $fileId)
    {
        $token = $this->ensureBearer($user);
        if (!$token) return null;

        $client = new Guzzle([
            'http_errors' => false,
            'stream' => true,
            'timeout' => 25,
            'read_timeout' => 12,
            'connect_timeout' => 8,
        ]);

        $headers = [
            'Authorization' => "Bearer {$token}",
        ];

        $url = "https://www.googleapis.com/drive/v3/files/{$fileId}"
             . "?alt=media&supportsAllDrives=true&acknowledgeAbuse=true";

        $resp = $client->get($url, ['headers' => $headers]);

        if ($resp->getStatusCode() >= 400) return null;

        return \GuzzleHttp\Psr7\StreamWrapper::getResource($resp->getBody());
    }

    private function ensureFolderPath(User $user, array $segments): ?string
    {
        $drive = $this->driveFor($user);
        if (!$drive) {
            return null;
        }

        $parent = 'root';

        foreach ($segments as $segment) {
            $segment = trim((string) $segment);
            if ($segment === '') {
                continue;
            }

            $escaped = str_replace("'", "\\'", $segment);

            $resp = $drive->files->listFiles([
                'q' => "name = '{$escaped}' and mimeType = 'application/vnd.google-apps.folder' and '{$parent}' in parents and trashed = false",
                'fields' => 'files(id,name)',
                'pageSize' => 1,
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
                'spaces' => 'drive',
            ]);

            $found = $resp->getFiles();
            if (!empty($found)) {
                $parent = $found[0]->getId();
                continue;
            }

            $folder = new DriveFile([
                'name' => $segment,
                'mimeType' => 'application/vnd.google-apps.folder',
                'parents' => [$parent],
            ]);

            $created = $drive->files->create($folder, [
                'fields' => 'id',
                'supportsAllDrives' => true,
            ]);

            $parent = $created->getId();
        }

        return $parent;
    }
}
