<?php

namespace App\Services\Storage;

use App\Contracts\FileProviderInterface;
use App\Models\User;
use App\Services\Storage\Dto\StorageFile;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\Response;

class OneDriveProvider implements FileProviderInterface
{
    private string $clientId;
    private string $clientSecret;
    private string $redirectUri;

    private const SCOPES = 'Files.ReadWrite.All offline_access User.Read';

    public function __construct()
    {
        $this->clientId = (string) config('services.onedrive.client_id', '');
        $this->clientSecret = (string) config('services.onedrive.client_secret', '');
        $this->redirectUri = (string) (config('services.onedrive.redirect') ?: url('/storage/onedrive/callback'));
    }

    /* =====================
     | AUTH
     ===================== */

    public function authUrl(Request $request): string
    {
        if ($ref = $request->headers->get('referer')) {
            session(['onedrive_auth_redirect' => $ref]);
        }

        return 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize?' .
            http_build_query([
                'client_id' => $this->clientId,
                'response_type' => 'code',
                'redirect_uri' => $this->redirectUri,
                'response_mode' => 'query',
                'scope' => self::SCOPES,
                'state' => csrf_token(),
            ]);
    }

    public function handleOAuthCallback(Request $request, User $user): void
    {
        $resp = Http::asForm()->post(
            'https://login.microsoftonline.com/common/oauth2/v2.0/token',
            [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'code' => $request->code,
                'redirect_uri' => $this->redirectUri,
                'grant_type' => 'authorization_code',
            ]
        )->throw();

        $tokens = $resp->json();
        $tokens['created'] = time();

        $user->onedrive_token = json_encode($tokens);
        $user->save();
    }

    public function ensureBearer(User $user): ?string
    {
        if (!$user->onedrive_token) return null;

        $t = json_decode($user->onedrive_token, true);
        $expires = ($t['created'] ?? 0) + ($t['expires_in'] ?? 3600) - 60;

        if (time() >= $expires) {
            if (empty($t['refresh_token'])) return null;

            try {
                $resp = Http::asForm()->post(
                    'https://login.microsoftonline.com/common/oauth2/v2.0/token',
                    [
                        'client_id' => $this->clientId,
                        'client_secret' => $this->clientSecret,
                        'grant_type' => 'refresh_token',
                        'refresh_token' => $t['refresh_token'],
                    ]
                )->throw();

                $new = $resp->json();
                $new['created'] = time();
                $new['refresh_token'] ??= $t['refresh_token'];

                $user->onedrive_token = json_encode($new);
                $user->save();

                return $new['access_token'];
            } catch (\Throwable $e) {
                return null;
            }
        }

        return $t['access_token'] ?? null;
    }

    public function disconnect(User $user): void
    {
        $user->onedrive_token = null;
        $user->save();
    }

    /* =====================
     | LIST / META
     ==================== */

    public function listFolders(User $user, string $parentId = 'root'): array
    {
        $token = $this->ensureBearer($user);
        if (!$token) return [];

        $url = $parentId === 'root'
            ? 'https://graph.microsoft.com/v1.0/me/drive/root/children'
            : "https://graph.microsoft.com/v1.0/me/drive/items/{$parentId}/children";

        try {
            $resp = Http::withToken($token)->get($url, [
                '$select' => 'id,name,folder,parentReference'
            ])->throw();

            return collect($resp->json()['value'] ?? [])
                ->filter(fn($i) => isset($i['folder']))
                ->map(function ($i) {
                    $parentPath = $i['parentReference']['path'] ?? '/drive/root';
                    return [
                        'id' => $i['id'],
                        'name' => $i['name'],
                        'path' => str_replace('/drive/root:', '', $parentPath . '/' . $i['name']),
                    ];
                })
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getFolderMeta(User $user, ?string $id): ?array
    {
        if (!$id || $id === 'root') return null;

        $token = $this->ensureBearer($user);
        if (!$token) return null;

        try {
            return Http::withToken($token)
                ->get("https://graph.microsoft.com/v1.0/me/drive/items/{$id}")
                ->json();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function listFolderFiles(User $user, string $folderId): array
    {
        // Implementação recursiva para encontrar todos os arquivos compatíveis
        $token = $this->ensureBearer($user);
        if (!$token) return [];

        // Resolve Root ID se necessário
        $rootId = $folderId;
        if ($folderId === 'root' || str_starts_with($folderId, '/')) {
            // Simplificação: assume que ID foi passado ou lida no chamador.
            // Se for path, teria que resolver. Vamos assumir ID válido para interface padrão.
            if ($folderId === 'root') {
                try {
                    $rootId = Http::withToken($token)->get('https://graph.microsoft.com/v1.0/me/drive/root')->json('id');
                } catch (\Exception $e) {
                    return [];
                }
            }
        }

        $allFiles = [];
        $stack = [$rootId];
        $allowed = ['.nsp', '.nsz', '.xci', '.xcz'];

        while (!empty($stack)) {
            $currentId = array_pop($stack);
            $url = "https://graph.microsoft.com/v1.0/me/drive/items/{$currentId}/children";

            do {
                try {
                    $resp = Http::withToken($token)->get($url, [
                        '$select' => 'id,name,size,folder,file,mimeType',
                        '$top' => 200,
                    ]);

                    if ($resp->failed()) break;

                    $json = $resp->json();
                    $url = $json['@odata.nextLink'] ?? null;

                    foreach ($json['value'] ?? [] as $item) {
                        if (isset($item['folder'])) {
                            $stack[] = $item['id'];
                            continue;
                        }

                        if (!isset($item['file'])) continue;

                        $nameLower = strtolower($item['name']);
                        foreach ($allowed as $ext) {
                            if (str_ends_with($nameLower, $ext)) {
                                $allFiles[] = new StorageFile(
                                    $item['id'],
                                    $item['name'],
                                    (int)($item['size'] ?? 0),
                                    $item['mimeType'] ?? 'application/octet-stream',
                                    $currentId
                                );
                                break;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    break;
                }
            } while ($url);
        }

        return $allFiles;
    }

    public function getFileMeta(User $user, string $fileId): ?StorageFile
    {
        $token = $this->ensureBearer($user);
        if (!$token) return null;

        try {
            // 1. Tenta direto
            $resp = Http::withToken($token)->get("https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}");

            // 2. Se falhar e tiver '!', tenta via drive específico
            if ($resp->failed() && str_contains($fileId, '!')) {
                [$d, $i] = explode('!', $fileId, 2);
                $resp = Http::withToken($token)->get("https://graph.microsoft.com/v1.0/drives/{$d}/items/{$i}");
            }

            if ($resp->failed()) return null;

            $json = $resp->json();

            return new StorageFile(
                $json['id'],
                $json['name'],
                (int)($json['size'] ?? 0),
                $json['file']['mimeType'] ?? ($json['mimeType'] ?? 'application/octet-stream'),
                $json['parentReference']['id'] ?? null
            );
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function uploadBytesForUser(User $user, string $bytes, string $filename, array $pathSegments): ?array
    {
        $token = $this->ensureBearer($user);
        if (!$token) return null;

        $folderId = $this->ensureFolderPath($token, $pathSegments);
        if (!$folderId) return null;

        $name = trim((string)$filename);
        if ($name === '') {
            $name = 'backup.zip';
        }

        $encodedName = rawurlencode($name);
        $url = "https://graph.microsoft.com/v1.0/me/drive/items/{$folderId}:/{$encodedName}:/content";

        try {
            $resp = Http::withToken($token)
                ->withHeaders(['Content-Type' => 'application/octet-stream'])
                ->withBody($bytes, 'application/octet-stream')
                ->put($url);

            if (!$resp->successful()) {
                Log::warning('OneDrive upload failed', [
                    'status' => $resp->status(),
                    'body' => $resp->body(),
                ]);
                return null;
            }

            $json = $resp->json();
            $parentPath = (string)($json['parentReference']['path'] ?? '');
            $resolvedPath = trim(str_replace('/drive/root:', '', $parentPath), '/');
            $filePath = $resolvedPath !== '' ? $resolvedPath . '/' . $name : $name;

            return [
                'id' => $json['id'] ?? null,
                'name' => $json['name'] ?? $name,
                'size' => (int)($json['size'] ?? strlen($bytes)),
                'path' => $filePath,
                'parent_id' => $json['parentReference']['id'] ?? null,
            ];
        } catch (\Throwable $e) {
            Log::warning('OneDrive upload exception', ['err' => $e->getMessage()]);
            return null;
        }
    }

    private function ensureFolderPath(string $token, array $segments): ?string
    {
        $segments = array_values(array_filter(array_map(function ($seg) {
            return trim((string)$seg);
        }, $segments), fn($seg) => $seg !== ''));

        if (empty($segments)) {
            return 'root';
        }

        $parentId = 'root';

        foreach ($segments as $segment) {
            $childrenUrl = $parentId === 'root'
                ? 'https://graph.microsoft.com/v1.0/me/drive/root/children'
                : "https://graph.microsoft.com/v1.0/me/drive/items/{$parentId}/children";

            $childId = null;
            $children = Http::withToken($token)->get($childrenUrl, [
                '$select' => 'id,name,folder',
                '$top' => 200,
            ]);

            if ($children->successful()) {
                foreach (($children->json()['value'] ?? []) as $item) {
                    if (($item['name'] ?? null) === $segment && isset($item['folder'])) {
                        $childId = $item['id'];
                        break;
                    }
                }
            }

            if (!$childId) {
                $createUrl = $parentId === 'root'
                    ? 'https://graph.microsoft.com/v1.0/me/drive/root/children'
                    : "https://graph.microsoft.com/v1.0/me/drive/items/{$parentId}/children";

                $created = Http::withToken($token)->post($createUrl, [
                    'name' => $segment,
                    'folder' => new \stdClass(),
                    '@microsoft.graph.conflictBehavior' => 'rename',
                ]);

                if (!$created->successful()) {
                    Log::warning('OneDrive ensure folder failed', [
                        'segment' => $segment,
                        'status' => $created->status(),
                        'body' => $created->body(),
                    ]);
                    return null;
                }

                $childId = $created->json()['id'] ?? null;
            }

            if (!$childId) {
                return null;
            }

            $parentId = $childId;
        }

        return $parentId;
    }

    public function downloadRange(User $user, string $fileId, int $start, int $length): string
    {
        $token = $this->ensureBearer($user);
        if (!$token) throw new \RuntimeException("No token for range");

        // Tenta url direta (/me/drive/items/...), se falhar tenta fallback para /drives/...
        $url = "https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}/content";

        // Verifica se é ID composto para fallback prévio (opcional, mas seguro)
        $isComposite = str_contains($fileId, '!');

        $client = new Guzzle(['timeout' => 60, 'http_errors' => false]);

        $headers = [
            'Authorization' => "Bearer {$token}",
            'Range' => 'bytes=' . $start . '-' . ($start + $length - 1),
        ];

        $response = $client->get($url, ['headers' => $headers]);

        if ($response->getStatusCode() >= 400 && $isComposite) {
            [$d, $i] = explode('!', $fileId, 2);
            $urlFallback = "https://graph.microsoft.com/v1.0/drives/{$d}/items/{$i}/content";
            $response = $client->get($urlFallback, ['headers' => $headers]);
        }

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException("Download failed: " . $response->getStatusCode());
        }

        return (string)$response->getBody();
    }

    /* =====================
     | STREAM / PROXY
     ===================== */

    public function streamFile(User $user, Request $req, string $fileId, ?string $filename = null): Response
    {
        $token = $this->ensureBearer($user);
        if (!$token) abort(401);

        $downloadName = $filename ?: "file_{$fileId}";
        if ($this->useNginxAccel()) {
            $directUrl = $this->resolveDirectDownloadUrl($token, $fileId);
            if (!empty($directUrl) && !str_contains($directUrl, '?')) {
                return $this->buildNginxAccelResponse($directUrl, null, $downloadName);
            }

            // Fallback para proxy PHP se o Graph não retornar downloadUrl.
            Log::warning("OneDrive downloadUrl unavailable/unsafe for accel, falling back to PHP stream for file {$fileId}");
        }

        $client = new \GuzzleHttp\Client([
            'http_errors' => false,
            'stream' => true,
            'allow_redirects' => true,
            'timeout' => 0,
            'read_timeout' => 0,
            'connect_timeout' => 10,
        ]);

        $headers = [
            'Authorization' => "Bearer {$token}",
        ];

        if ($range = $req->header('Range')) {
            $headers['Range'] = $range;
        }

        // Microsoft Graph /content may fail on HEAD after redirects.
        // Fetch headers using GET upstream and return empty body locally for HEAD.
        $upstreamMethod = $req->isMethod('HEAD') ? 'GET' : $req->method();

        // Tenta padrão
        $url = "https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}/content";
        $resp = $client->request($upstreamMethod, $url, ['headers' => $headers]);

        // Fallback para drives compartilhados
        if ($resp->getStatusCode() >= 400 && str_contains($fileId, '!')) {
            [$d, $i] = explode('!', $fileId, 2);
            $url = "https://graph.microsoft.com/v1.0/drives/{$d}/items/{$i}/content";
            $resp = $client->request($upstreamMethod, $url, ['headers' => $headers]);
        }

        if ($resp->getStatusCode() >= 400) {
            abort($resp->getStatusCode(), 'File not found or accessible on OneDrive');
        }

        /* =========================
         | HEADERS
         ========================= */
        $fnAscii = preg_replace('/[^\x20-\x7E]/', '_', $downloadName);
        $fnUtf8 = rawurlencode($downloadName);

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

        if ($req->isMethod('HEAD')) {
            return response('', $resp->getStatusCode(), $out);
        }

        /* =========================
         | STREAM
         ========================= */
        /* =========================
         | STREAM
         ========================= */
        $body = $resp->getBody();
        $status = $resp->getStatusCode();
        $askedRange = $req->header('Range');

        /*
         | SWITCH REQUIREMENT:
         | If client asked Range → response MUST be 206 with valid Content-Range
         */
        if ($askedRange && $status === 200) {
            return response('Range Not Satisfied', 416, [
                'Accept-Ranges' => 'bytes'
            ]);
        }

        /*
         | Ensure Content-Range exists on partial responses
         */
        if ($status === 206 && empty($out['Content-Range'])) {
            return response('Invalid Partial Response', 500);
        }

        $out['Connection'] = 'close';
        $out['Via'] = 'npshop-onedrive-proxy';

        return new StreamedResponse(
            function () use ($body) {

                ignore_user_abort(true);
                @set_time_limit(0);

                // Desliga buffering e gzip (CRÍTICO em shared host)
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

    private function resolveDirectDownloadUrl(string $token, string $fileId): ?string
    {
        $targets = [
            "https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}",
        ];

        if (str_contains($fileId, '!')) {
            [$d, $i] = explode('!', $fileId, 2);
            $targets[] = "https://graph.microsoft.com/v1.0/drives/{$d}/items/{$i}";
        }

        foreach ($targets as $target) {
            try {
                $resp = Http::withToken($token)->get($target, [
                    '$select' => '@microsoft.graph.downloadUrl',
                ]);

                if (!$resp->successful()) {
                    continue;
                }

                $json = $resp->json();
                $url = is_array($json) ? ($json['@microsoft.graph.downloadUrl'] ?? null) : null;
                if (is_string($url) && $url !== '') {
                    return $url;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    private function buildNginxAccelResponse(string $upstreamUrl, ?string $bearerToken, string $downloadName): Response
    {
        $fnAscii = preg_replace('/[^\x20-\x7E]/', '_', $downloadName);
        $fnUtf8 = rawurlencode($downloadName);

        $query = ['u' => $upstreamUrl];
        if (!empty($bearerToken)) {
            $query['at'] = $bearerToken;
        }

        return response('', 200, [
            'X-Accel-Redirect' => '/_protected_stream?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986),
            'X-Accel-Buffering' => 'no',
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => "attachment; filename=\"{$fnAscii}\"; filename*=UTF-8''{$fnUtf8}",
            'Via' => 'npshop-nginx-accel',
        ]);
    }

    public function fileExists(User $user, string $fileId): bool
    {
        $token = $this->ensureBearer($user);
        if (!$token) return false;

        try {
            $resp = Http::withToken($token)
                ->get("https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}");

            if ($resp->successful()) {
                return true;
            }

            // Fallback para drives compartilhados
            if ($resp->status() === 404 && str_contains($fileId, '!')) {
                [$d, $i] = explode('!', $fileId, 2);

                $resp = Http::withToken($token)
                    ->get("https://graph.microsoft.com/v1.0/drives/{$d}/items/{$i}");

                return $resp->successful();
            }

            if (in_array($resp->status(), [404, 403, 410])) {
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning("OneDrive exists check unknown error (assuming temporary): " . $e->getMessage());
            return true;
        }
    }

    public function getFileSize(User $user, string $fileId): int
    {
        $token = $this->ensureBearer($user);
        if (!$token) return 0;

        try {
            $url = "https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}";
            if (str_contains($fileId, '!')) {
                [$d, $i] = explode('!', $fileId, 2);
                $url = "https://graph.microsoft.com/v1.0/drives/{$d}/items/{$i}";
            }
            $resp = Http::withToken($token)->get($url);
            if ($resp->successful()) {
                return (int) ($resp->json()['size'] ?? 0);
            }
            return 0;
        } catch (\Throwable $e) {
            Log::warning('OneDrive getFileSize error: ' . $e->getMessage());
            return 0;
        }
    }

    public function createPublicLink(User $user, string $fileId): ?string
    {
        $token = $this->ensureBearer($user);
        if (!$token) return null;

        try {
            $url = "https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}/createLink";
            if (str_contains($fileId, '!')) {
                [$d, $i] = explode('!', $fileId, 2);
                $url = "https://graph.microsoft.com/v1.0/drives/{$d}/items/{$i}/createLink";
            }

            $resp = Http::withToken($token)->post($url, [
                'type' => 'view',
                'scope' => 'anonymous'
            ]);

            if ($resp->successful()) {
                // Return webUrl of the link
                return $resp->json()['link']['webUrl'] ?? null;
            }

            // Se falhar (ex: já existe), tenta listar permissões ou ignora se for erro de permissão
            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }
    public function getFileStream(User $user, string $fileId)
    {
        $token = $this->ensureBearer($user);
        if (!$token) return null;

        $client = new \GuzzleHttp\Client([
            'http_errors' => false,
            'stream' => true,
            'timeout' => 25,
            'read_timeout' => 12,
            'connect_timeout' => 8,
        ]);

        $headers = ['Authorization' => "Bearer {$token}"];
        $url = "https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}/content";

        $resp = $client->get($url, ['headers' => $headers]);

        if ($resp->getStatusCode() >= 400 && str_contains($fileId, '!')) {
            [$d, $i] = explode('!', $fileId, 2);
            $url = "https://graph.microsoft.com/v1.0/drives/{$d}/items/{$i}/content";
            $resp = $client->get($url, ['headers' => $headers]);
        }

        if ($resp->getStatusCode() >= 400) return null;

        return \GuzzleHttp\Psr7\StreamWrapper::getResource($resp->getBody());
    }

    public function deleteFileForUser(User $user, string $fileId): bool
    {
        $token = $this->ensureBearer($user);
        if (!$token) {
            return false;
        }

        $targets = [
            "https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}",
        ];

        if (str_contains($fileId, '!')) {
            [$d, $i] = explode('!', $fileId, 2);
            $targets[] = "https://graph.microsoft.com/v1.0/drives/{$d}/items/{$i}";
        }

        foreach ($targets as $target) {
            try {
                $resp = Http::withToken($token)->delete($target);
                if ($resp->successful() || $resp->status() === 404) {
                    return true;
                }
            } catch (\Throwable $e) {
                Log::warning('OneDrive delete exception', [
                    'file_id' => $fileId,
                    'target' => $target,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return false;
    }
}
