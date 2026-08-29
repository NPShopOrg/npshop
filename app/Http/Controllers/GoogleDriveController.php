<?php

namespace App\Http\Controllers;

use App\Models\DeviceCode;
use App\Models\Game;
use App\Models\GameFolder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use GuzzleHttp\Client as GuzzleClient;
use Google\Client;
use Google\Service\Drive;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use App\Nintendo\Services\NspSnifferService;
use Illuminate\Support\Facades\Cache;
use App\Jobs\ProcessSelectedFilesJob;
use Illuminate\Support\Str;
use Google\Service\Drive\DriveFile;
use Google\Service\Exception as GoogleServiceException;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\GoogleDriveReconnectService;
use App\Services\DeviceAuth;

class GoogleDriveController extends Controller
{
    private const IMPORT_DISABLED_MESSAGE = 'Importação de jogos via Google Drive está temporariamente desabilitada. O login Google permanece disponível apenas para saves enquanto corrigimos os problemas atuais de Google Drive e OneDrive.';

    private $client;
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
    public function proxyDriveFile(Request $req, string $fileId)
    {
        // === Identifica o dono (mesmo que antes) ===
        // Busca TODOS os jogos com este arquivo para encontrar um dono com token válido
        $games = Game::where(function ($q) use ($fileId) {
            $q->where('url', $fileId)->orWhere('url', 'like', "%{$fileId}%");
        })->get();

        $user = null;
        $accessToken = null;

        foreach ($games as $game) {
            $u = \App\Models\User::find($game->user_id);
            if ($u) {
                $token = $this->ensureBearerFor($u);
                if ($token) {
                    $user = $u;
                    $accessToken = $token;
                    $filename = $game->filename; // Guarda o nome do arquivo para usar
                    $fileSize = $game->fileSize;
                    break;
                }
            }
        }

        // Se não achou usuário com token, TENTA REDIRECIONAR (Arquivo Público)
        if (!$accessToken) {
            return redirect("https://drive.google.com/uc?export=download&id={$fileId}");
        }

        // Token Google
        // $accessToken já definido acima

        // URLs do Drive
        $metaUrl = "https://www.googleapis.com/drive/v3/files/{$fileId}?fields=id,name,size,mimeType,md5Checksum,modifiedTime,etag&supportsAllDrives=true";
        $upstreamUrl = "https://www.googleapis.com/drive/v3/files/{$fileId}?alt=media&supportsAllDrives=true&acknowledgeAbuse=true";

        // Cabeçalhos encaminhados do cliente
        $forwardIn = ['Range', 'If-Range', 'If-None-Match', 'If-Modified-Since', 'User-Agent', 'Accept', 'Accept-Encoding'];
        $baseHeaders = ['Authorization' => "Bearer {$accessToken}"];
        foreach ($forwardIn as $h) {
            $v = $req->header($h);
            if (!is_null($v)) $baseHeaders[$h] = $v;
        }
        $baseHeaders['X-Forwarded-For'] = $req->ip();
        $baseHeaders['X-Forwarded-Proto'] = $req->isSecure() ? 'https' : 'http';

        $client = new GuzzleClient([
            'http_errors' => false,
            'connect_timeout' => 10,
            'read_timeout' => 0, // Sem timeout de leitura (importante para arquivos grandes)
            'timeout' => 0,
            'allow_redirects' => true,
            'verify' => false, // Evita erros de certificado SSL no upstream
        ]);

        $method = strtoupper($req->method());
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return response('method_not_allowed', 405)->header('Allow', 'GET, HEAD');
        }

        // ===== (1) Busca metadados do arquivo (files.get) =====
        $meta = [
            'name' => $game->filename ?: null,
            'size' => $game->fileSize ?: null,
            'mimeType' => null,
            'md5Checksum' => null,
            'modifiedTime' => null,
            'etag' => null,
        ];
        try {
            $m = $client->request('GET', $metaUrl, ['headers' => ['Authorization' => "Bearer {$accessToken}"]]);
            if ($m->getStatusCode() === 200) {
                $j = json_decode((string)$m->getBody(), true) ?: [];
                $meta['name'] = $j['name'] ?? $meta['name'];
                $meta['size'] = isset($j['size']) ? (int)$j['size'] : $meta['size'];
                $meta['mimeType'] = $j['mimeType'] ?? $meta['mimeType'];
                $meta['md5Checksum'] = $j['md5Checksum'] ?? $meta['md5Checksum'];
                $meta['modifiedTime'] = $j['modifiedTime'] ?? $meta['modifiedTime'];
                // v3 não garante ETag no corpo; pode vir em header:
                $meta['etag'] = $m->getHeaderLine('ETag') ?: $meta['etag'];
            }
        } catch (\Throwable $e) {
            // silencioso: seguem metadados do DB se falhar
        }

        // ===== (2) Permite override do nome via querystring ?fn=... (útil p/ casar com o que o Tinfoil exibe) =====
        $overrideFn = trim((string)$req->query('fn', ''));
        $downloadName = $overrideFn !== '' ? $overrideFn : ($meta['name'] ?: "file_{$fileId}");

        // Nome sempre seguro/UTF-8
        $fnAscii = preg_replace('/[^\x20-\x7E]/', '_', $downloadName);
        $fnAscii = str_replace(['"', '\\'], '_', $fnAscii);
        $fnUtf8 = rawurlencode($downloadName);

        // ===== (3) HEAD curto: responde só com headers, sem abrir o stream alt=media =====
        if ($method === 'HEAD') {
            $headersOut = [
                'Content-Type' => $meta['mimeType'] ?: 'application/octet-stream',
                'Accept-Ranges' => 'bytes',
                'Cache-Control' => 'private, max-age=0',
                'Content-Disposition' => "attachment; filename=\"{$fnAscii}\"; filename*=UTF-8''{$fnUtf8}",
                'X-File-Name' => $downloadName,
                'X-File-Size' => $meta['size'] !== null ? (string)$meta['size'] : '',
                'X-File-MD5' => $meta['md5Checksum'] ?: '',
                'X-File-Modified' => $meta['modifiedTime'] ?: '',
                'X-Accel-Buffering' => 'no',
                'X-Content-Type-Options' => 'nosniff',
                'Via' => 'npshop-dl-proxy',
            ];
            if ($meta['size']) $headersOut['Content-Length'] = (string)$meta['size'];
            if ($meta['etag']) $headersOut['ETag'] = $meta['etag'];
            if ($meta['modifiedTime']) $headersOut['Last-Modified'] = gmdate('D, d M Y H:i:s', strtotime($meta['modifiedTime'])) . ' GMT';

            return response('', 200, $headersOut);
        }

        // ===== (4) GET com stream: abre alt=media e repassa headers + enriquece com metadados =====
        try {
            $resp = $client->request('GET', $upstreamUrl, [
                'headers' => $baseHeaders,
                'stream' => true,
            ]);
        } catch (\Throwable $e) {
            return response('upstream_error: ' . $e->getMessage(), 502);
        }

        $status = $resp->getStatusCode();
        $body = $resp->getBody();

        // Headers permitidos do upstream
        $allowed = [
            'Content-Type', 'Content-Length', 'Content-Encoding', 'Cache-Control', 'ETag',
            'Last-Modified', 'Accept-Ranges', 'Content-Range', 'Vary', 'Date', 'Expires',
            'Content-Disposition'
        ];
        $out = [];
        foreach ($resp->getHeaders() as $name => $values) {
            if (in_array($name, $allowed, true)) {
                $out[$name] = implode(', ', $values);
            }
        }

        // Força/Completa metadados úteis se faltarem
        if (empty($out['Content-Type'])) {
            $out['Content-Type'] = $meta['mimeType'] ?: 'application/octet-stream';
        }
        if (empty($out['Accept-Ranges'])) {
            $out['Accept-Ranges'] = 'bytes';
        }
        if (empty($out['Content-Length']) && $meta['size']) {
            // Não definir Content-Length se upstream respondeu 206 com Content-Range já setado
            if (!isset($out['Content-Range'])) {
                $out['Content-Length'] = (string)$meta['size'];
            }
        }
        if (empty($out['Last-Modified']) && $meta['modifiedTime']) {
            $out['Last-Modified'] = gmdate('D, d M Y H:i:s', strtotime($meta['modifiedTime'])) . ' GMT';
        }
        if (empty($out['ETag']) && $meta['md5Checksum']) {
            // não é um ETag "oficial", mas ajuda cache do cliente
            $out['ETag'] = '"md5-' . $meta['md5Checksum'] . '"';
        }

        // Sempre garanta Content-Disposition com nome legível
        $hasCD = isset($out['Content-Disposition']) && stripos($out['Content-Disposition'], 'filename=') !== false;
        if (!$hasCD) {
            $out['Content-Disposition'] = "attachment; filename=\"{$fnAscii}\"; filename*=UTF-8''{$fnUtf8}";
        }

        // Extras informativos (não quebram cache/content)
        $out['X-File-Name'] = $downloadName;
        if ($meta['size']) $out['X-File-Size'] = (string)$meta['size'];
        if ($meta['md5Checksum']) $out['X-File-MD5'] = $meta['md5Checksum'];
        if ($meta['modifiedTime']) $out['X-File-Modified'] = $meta['modifiedTime'];
        $out['X-Accel-Buffering'] = 'no';
        $out['X-Content-Type-Options'] = 'nosniff';
        $out['Via'] = 'npshop-dl-proxy';

        // Ajustes p/ streaming em hospedagem compartilhada
        ignore_user_abort(true);
        @set_time_limit(0);
        if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', 'off');
        @ini_set('implicit_flush', '1');

        while (ob_get_level() > 0) ob_end_flush();
        flush();

        return new StreamedResponse(function () use ($body) {

            $chunk = 32768;   // maior = menos CPU
            $sleep = 1500;    // microdelay evita burst

            while (!$body->eof()) {
                echo $body->read($chunk);
                flush();

                // Reduz CPU + IO burst (ESSENCIAL em shared host)
                usleep($sleep);
            }

        }, $status, $out);
    }
    public function redirectToGoogle(\Illuminate\Http\Request $request)
    {
        // Salva a URL de origem para redirecionar de volta após o login
        $referer = $request->headers->get('referer');
        if ($referer && str_starts_with($referer, config('app.url'))) {
            session(['google_auth_redirect' => $referer]);
        } elseif ($referer && str_starts_with($referer, '/')) {
            session(['google_auth_redirect' => url($referer)]);
        }

        return redirect()->away($this->client->createAuthUrl());
    }

    private function makeDriveForUserId(int $userId): ?\Google\Service\Drive
    {
        $user = \App\Models\User::find($userId);
        if (!$user) return null;
        $bearer = $this->ensureBearerFor($user);
        if (!$bearer) return null;

        $client = new \Google\Client();
        $client->setAccessToken(['access_token' => $bearer]);
        // IMPORTANTE: use o mesmo escopo que você já configurou no __construct (Drive::DRIVE_FILE)
        return new \Google\Service\Drive($client);
    }
    private function hydrateDriveMetadata(string $fileId, int $userId): ?\Google\Service\Drive\DriveFile
    {
        try {
            $drive = $this->makeDriveForUserId($userId);
            if (!$drive) return null;

            /** @var \Google\Service\Drive\DriveFile $f */
            $f = $drive->files->get($fileId, [
                'fields' => 'id,name,mimeType,size,md5Checksum,modifiedTime,parents',
                'supportsAllDrives' => true,
            ]);
            return $f;
        } catch (\Throwable $e) {
            \Log::debug('hydrateDriveMetadata falhou', ['id' => $fileId, 'err' => $e->getMessage()]);
            return null;
        }
    }
    public function ensureBearerFor(User $user): ?string
    {
        if (!$user || !$user->google_token) return null;

        /** @var GoogleDriveProvider $provider */
        $provider = app(GoogleDriveProvider::class);

        return $provider->ensureBearer($user);
    }
    public function handleGoogleCallback(Request $request)
    {
        Log::info('[GoogleAuth] Callback started', [
            'has_code' => $request->has('code'),
            'params' => $request->all(),
            'user_id' => Auth::id()
        ]);

        if (!$request->has('code')) {
            $error = $request->input('error', 'unknown');
            Log::error('[GoogleAuth] No code in callback', ['error' => $error]);
            return redirect()->route('settings.index')->with('error', 'Erro ao autenticar: ' . $error);
        }

        try {
            $tokenData = $this->client->fetchAccessTokenWithAuthCode($request->input('code'));

            // Verifica se houve erro no retorno do fetch
            if (isset($tokenData['error'])) {
                Log::error('[GoogleAuth] Error fetching token', ['token_data' => $tokenData]);
                return redirect()->route('settings.index')->with('error', 'Erro ao obter token: ' . ($tokenData['error_description'] ?? $tokenData['error']));
            }

            Log::info('[GoogleAuth] Token fetched successfully', [
                'keys' => array_keys($tokenData ?? []),
                'expires_in' => $tokenData['expires_in'] ?? 'N/A'
            ]);

        } catch (\Exception $e) {
            Log::error('[GoogleAuth] Exception fetching token', ['msg' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return redirect()->route('settings.index')->with('error', 'Exceção ao conectar Google: ' . $e->getMessage());
        }

        $user = \Auth::user();
        if (!$user) {
            Log::error('[GoogleAuth] No authenticated user found during callback');
            return redirect()->route('login')->with('error', 'Sessão expirada. Faça login novamente.');
        }

        $savedToken = json_decode((string) $user->google_token, true) ?: [];
        if (!isset($tokenData['refresh_token']) && !empty($savedToken['refresh_token'])) {
            $tokenData['refresh_token'] = $savedToken['refresh_token'];
        }

        $user->google_token = json_encode($tokenData);
        $user->save();
        $restoredGames = app(GoogleDriveReconnectService::class)->restoreQuarantinedGames($user);
        Log::info('[GoogleAuth] Token saved for user', ['user_id' => $user->id]);

        $redirect = session('google_auth_redirect', route('dashboard'));
        session()->forget('google_auth_redirect');

        Log::info('[GoogleAuth] Redirecting to', ['url' => $redirect]);

        $message = 'Conectado ao Google Drive com sucesso!';
        if ($restoredGames > 0) {
            $message .= " {$restoredGames} jogo(s) foram reativados.";
        }

        return redirect($redirect)->with('success', $message);
    }
    public function deviceAccessToken(Request $req)
    {
        $versionGate = DeviceAuth::validateMinimumAppVersion($req);
        if ($versionGate && !($versionGate['ok'] ?? false)) {
            return response()->json([
                'error' => $versionGate['error'],
                'app_version' => $versionGate['app_version'] ?? null,
                'min_app_version' => $versionGate['min_app_version'] ?? null,
            ], (int) ($versionGate['code'] ?? 426));
        }

        $deviceId = strtoupper((string)$req->header('X-Device-ID', ''));
        if (!$deviceId) {
            return response()->json(['error' => 'missing_device_id'], 400);
        }

        $owner = \App\Models\DeviceCode::where('device_id', $deviceId)
            ->where('status', 'approved')
            ->latest()
            ->first();

        if (!$owner) {
            return response()->json(['error' => 'device_not_approved'], 403);
        }

        $user = \App\Models\User::find($owner->user_id);
        if (!$user) {
            return response()->json(['error' => 'user_not_found'], 404);
        }

        // Usa seu helper que renova com refresh_token quando necessário
        $token = $this->ensureBearerFor($user);
        if (!$token) {
            $saved = json_decode((string) $user->google_token, true) ?: [];
            $error = empty($saved)
                ? 'no_google_token'
                : (isset($saved['error']) ? 'invalid_google_token' : 'google_token_refresh_failed');

            return response()->json(['error' => $error], 401);
        }

        return response()->json([
            'access_token' => $token,
            // opcional: tempo de vida estimado (se tiver)
        ]);
    }

    public function updateTokenviaSwitch(Request $req)
    {
        $versionGate = DeviceAuth::validateMinimumAppVersion($req);
        if ($versionGate && !($versionGate['ok'] ?? false)) {
            return response()->json([
                'error' => $versionGate['error'],
                'app_version' => $versionGate['app_version'] ?? null,
                'min_app_version' => $versionGate['min_app_version'] ?? null,
            ], (int) ($versionGate['code'] ?? 426));
        }

        $deviceId = strtoupper((string)$req->header('X-Device-ID', ''));
        if (!$deviceId) {
            return response()->json(['error' => 'missing_device_id'], 400);
        }

        $owner = \App\Models\DeviceCode::where('device_id', $deviceId)
            ->where('status', 'approved')
            ->latest()
            ->first();

        if (!$owner) {
            return response()->json(['error' => 'device_not_approved'], 403);
        }

        $user = \App\Models\User::find($owner->user_id);
        if (!$user) {
            return response()->json(['error' => 'user_not_found'], 404);
        }

        $saved = json_decode((string)$user->google_token, true) ?: [];
        $refresh = (string)($saved['refresh_token'] ?? '');
        if ($refresh === '') {
            return response()->json(['error' => 'no_refresh_token'], 422);
        }

        $token = $this->ensureBearerFor($user);
        if (!$token) {
            $error = isset($saved['error']) ? 'invalid_google_token' : 'google_token_refresh_failed';
            return response()->json(['error' => $error], 401);
        }

        return response()->json([
            'access_token' => $token,
            'token_endpoint' => 'https://oauth2.googleapis.com/token',
            'client_id' => (string) config('services.google.client_id', ''),
            'client_secret' => (string) config('services.google.client_secret', ''),
            'refresh_token' => $refresh,
            'scope' => 'https://www.googleapis.com/auth/drive.file',
        ]);
    }
    public function updateToken(Request $request)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        $user = \Auth::user();

        if (!$user->google_token) {
            return response()->json(['error' => 'Usuário não conectado ao Google Drive'], 401);
        }

        $token = $this->ensureBearerFor($user);
        if (!$token) {
            return response()->json(['error' => 'Token Google inválido. Reconecte a conta.'], 401);
        }

        $saved = json_decode((string) $user->fresh()->google_token, true) ?: [];

        return response()->json([
            'access_token' => $token,
            'expires_in' => $saved['expires_in'] ?? null,
            'created' => $saved['created'] ?? null,
            'scope' => $saved['scope'] ?? null,
            'token_type' => $saved['token_type'] ?? 'Bearer',
        ]);
    }
    public function processFiles(Request $request)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        try {
            $user = \Auth::user();
            if (!$user) {
                return response()->json(['message' => 'auth_required'], 401);
            }

            if (!$user->google_token) {
                return response()->json(['message' => 'Google Drive não conectado.'], 401);
            }

            $fileIds = (array) ($request->input('file_ids') ?? []);
            $fileIds = array_values(array_filter($fileIds, fn($id) => !empty($id)));

            if (empty($fileIds)) {
                return response()->json(['message' => 'Nenhum arquivo selecionado.'], 400);
            }

            /** @var \App\Services\Storage\GoogleDriveProvider $provider */
            $provider = app(\App\Services\Storage\GoogleDriveProvider::class);

            if (!$provider->ensureBearer($user)) {
                return response()->json(['message' => 'Token Google inválido. Reconecte.'], 401);
            }

            // 🔥 NÃO BUSCAR METADATA AQUI (isso causava o 504)

            $jobId = (string) \Illuminate\Support\Str::uuid();
            $key = "npshop:job:$jobId";

            $state = [
                'status' => 'queued',
                'total' => count($fileIds),
                'idx' => 0,
                'ok' => 0,
                'err' => 0,
                'current' => null,
                'errors' => [],
                'user_id' => $user->id,
                'owner_id' => $user->id,
                'started_at' => now()->toIso8601String(),
                'finished_at' => null,
            ];

            \Cache::put($key, $state, now()->addHours(6));

            // 🚀 Resposta imediata
            $response = response()->json(['job_id' => $jobId], 200);

            if (function_exists('fastcgi_finish_request')) {
                $response->send();
                fastcgi_finish_request();
            } else {
                $content = $response->getContent();

                if (!headers_sent()) {
                    header('Content-Type: application/json');
                    header('Content-Length: ' . strlen($content));
                    header('Connection: close');
                    http_response_code(200);
                }

                echo $content;

                ignore_user_abort(true);
                while (ob_get_level() > 0) ob_end_flush();
                flush();
            }

            // 🚀 Dispatch REAL (sem bloquear)
            try {
                dispatch(new \App\Jobs\ProcessSelectedFilesJob(
                    jobId: $jobId,
                    userId: $user->id,
                    fileIds: $fileIds // 👈 agora só IDs
                ))->onQueue('default');

            } catch (\Throwable $e) {
                \Log::error("Dispatch failed: " . $e->getMessage());

                $state['status'] = 'failed';
                $state['error'] = $e->getMessage();
                \Cache::put($key, $state, now()->addHours(6));
            }

            return; // encerra aqui

        } catch (\Throwable $e) {

            \Log::error('processFiles failed', [
                'msg' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);

            return response()->json([
                'message' => 'process_files_failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }    private function ensureFolderPathForUser(int $userId, array $segments): ?string
    {
        $drive = $this->makeDriveForUserId($userId);
        if (!$drive) return null;

        $parent = 'root';
        foreach ($segments as $seg) {
            $seg = trim((string)$seg);
            if ($seg === '') continue;

            // escapa apóstrofos para a query do Drive
            $name = str_replace("'", "\\'", $seg);

            $resp = $drive->files->listFiles([
                'q' => "name = '{$name}' and mimeType = 'application/vnd.google-apps.folder' and '{$parent}' in parents and trashed = false",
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

            // cria a pasta
            $meta = new DriveFile([
                'name' => $seg,
                'mimeType' => 'application/vnd.google-apps.folder',
                'parents' => [$parent],
            ]);

            $created = $drive->files->create($meta, [
                'fields' => 'id',
                'supportsAllDrives' => true,
            ]);

            $parent = $created->getId();
        }

        return $parent;
    }

    public function driveUploadBytesForUser(
        int    $userId,
        string $bytes,
        string $filename,
        string $mime,
        array  $pathSegments
    ): ?array
    {
        $drive = $this->makeDriveForUserId($userId);
        if (!$drive) return null;

        $folderId = $this->ensureFolderPathForUser($userId, $pathSegments);
        if (!$folderId) return null;

        $meta = new DriveFile([
            'name' => $filename,
            'parents' => [$folderId],
        ]);

        try {
            // multipart: garante que os metadados (parents) sejam respeitados
            $file = $drive->files->create($meta, [
                'data' => $bytes,
                'mimeType' => $mime ?: 'application/octet-stream',
                'uploadType' => 'multipart',
                'fields' => 'id,name,size,md5Checksum,parents,webViewLink,webContentLink',
                'supportsAllDrives' => true,
            ]);
        } catch (GoogleServiceException $e) {
            \Log::warning('drive.create failed', ['msg' => $e->getMessage()]);
            return null;
        }

        // sanity: se veio sem parent (raro, mas acontece), força o parent
        $parents = (array)($file->getParents() ?? []);
        if (empty($parents)) {
            try {
                $file = $drive->files->update($file->getId(), new DriveFile(), [
                    'addParents' => $folderId,
                    'fields' => 'id,name,size,md5Checksum,parents,webViewLink,webContentLink',
                    'supportsAllDrives' => true,
                ]);
                $parents = (array)($file->getParents() ?? []);
            } catch (\Throwable $e) {
                \Log::warning('drive.update addParents failed', [
                    'file' => $file->getId(), 'err' => $e->getMessage()
                ]);
            }
        }

        return [
            'id' => $file->getId(),
            'name' => $file->getName(),
            'size' => (int)$file->getSize(),
            'md5' => $file->getMd5Checksum(),
            'parents' => $parents,
            'folder_id' => $folderId,
            'webViewLink' => $file->getWebViewLink(),
            'webContentLink' => $file->getWebContentLink(),
        ];
    }

// === helpers para normalização de uploads ===
    public static function detectMagic(string $bytes): string
    {
        if (strlen($bytes) >= 2 && $bytes[0] === "\x1F" && $bytes[1] === "\x8B") return 'gzip';
        if (strlen($bytes) >= 4 && substr($bytes, 0, 4) === "PK\x03\x04") return 'zip_lfh';
        if (strlen($bytes) >= 4 && substr($bytes, 0, 4) === "PK\x05\x06") return 'zip_eocd';
        return 'other';
    }

    private static function forceExt(string $name, string $ext): string
    {
        $name = preg_replace('/[^\w\-. ]+/', '_', $name);
        if (!preg_match('/\.' . preg_quote($ext, '/') . '$/i', $name)) {
            $name .= '.' . $ext;
        }
        return $name;
    }

    public static function normalizeUploadedZip(string $raw, string $origFilename): array
    {
        $magic = self::detectMagic($raw);

        // Reparo para ZIP "streaming" (sem EOCD): reconstrói um ZIP válido
        $fixStreaming = function (string $buf, string $nameForExt): array {
            $entries = [];
            $len = strlen($buf);
            $pos = 0;

            while (true) {
                $i = strpos($buf, "PK\x03\x04", $pos);
                if ($i === false || $i + 30 > $len) break;

                // Local File Header (30 bytes)
                $h = @unpack(
                    'Vsig/vver/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnlen/velen',
                    substr($buf, $i, 30)
                );
                if (!is_array($h) || ($h['sig'] ?? 0) !== 0x04034B50) { // 'PK\x03\x04'
                    break;
                }

                // chaves corretas: ver, flags, method, time, date, crc, comp, uncomp, nlen, elen
                $nlen = (int)($h['nlen'] ?? 0);
                $elen = (int)($h['elen'] ?? 0);
                $flags = (int)($h['flags'] ?? 0);
                $method = (int)($h['method'] ?? 0);
                $compSz = (int)($h['comp'] ?? 0);

                // valida offsets
                $hdrEnd = $i + 30;
                $nameEnd = $hdrEnd + $nlen;
                $dataOff = $nameEnd + $elen;
                if ($dataOff > $len) break;

                $name = substr($buf, $hdrEnd, max(0, $nlen));

                // próximo header para inferir limites
                $nextHeader = strpos($buf, "PK\x03\x04", $dataOff);
                $nextHeader = ($nextHeader === false) ? $len : $nextHeader;

                // Data Descriptor (opcional, flag bit 3) — assinatura PK 07 08 (nem sempre presente)
                $ddPos = strpos($buf, "PK\x07\x08", $dataOff);
                $hasDD = ($ddPos !== false && $ddPos < $nextHeader);

                // delimita fim dos dados comprimidos
                $compEnd = null;
                if (($flags & 0x08) !== 0) {
                    // tamanhos não confiáveis no header → usa DD se houver; senão até próximo header
                    $compEnd = $hasDD ? $ddPos : $nextHeader;
                } else {
                    // tamanhos estão no header
                    $compEnd = $dataOff + $compSz;
                    if ($compEnd > $nextHeader) $compEnd = $nextHeader; // sanidade
                }
                if ($compEnd < $dataOff) break;

                $compData = substr($buf, $dataOff, $compEnd - $dataOff);

                // descompacta (0 = stored, 8 = deflate)
                if ($method === 0) {
                    $data = $compData;
                } elseif ($method === 8) {
                    $data = @gzinflate($compData);
                    if ($data === false) $data = ''; // evita erro duro
                } else {
                    // método não suportado — pula entrada e segue
                    $pos = $nextHeader;
                    continue;
                }

                // nome seguro
                $safeName = ltrim(str_replace("\0", '', $name), "/\\");
                if ($safeName === '') $safeName = 'file_' . count($entries);

                // cria diretório no Zip apenas se o nome tiver subpastas
                $entries[] = ['name' => $safeName, 'data' => $data];

                // avança pos: se havia DD, pula 4 (sig) + 12 (crc, comp, uncomp)
                if ($hasDD) {
                    $afterDD = $ddPos + 16;
                    $pos = max($afterDD, $nextHeader);
                } else {
                    $pos = $nextHeader;
                }
            }

            // reempacota em ZIP (com EOCD)
            $tmp = tempnam(sys_get_temp_dir(), 'nps_') . '.zip';
            $zip = new \ZipArchive();
            if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                foreach ($entries as $e) {
                    $dir = dirname($e['name']);
                    if ($dir !== '.' && $dir !== '') $zip->addEmptyDir($dir);
                    $zip->addFromString($e['name'], $e['data']);
                }
                $zip->close();
                $fixed = file_get_contents($tmp);
                @unlink($tmp);

                return [
                    'bytes' => $fixed,
                    'filename' => self::forceExt($nameForExt, 'zip'),
                    'content_type' => 'application/zip',
                ];
            }

            // fallback bruto
            return [
                'bytes' => $buf,
                'filename' => self::forceExt($nameForExt, 'bin'),
                'content_type' => 'application/octet-stream',
            ];
        };

        // Casos
        if ($magic === 'zip_lfh') {
            $hasEOCD = strpos($raw, "PK\x05\x06") !== false;
            return $hasEOCD
                ? ['bytes' => $raw, 'filename' => self::forceExt($origFilename, 'zip'), 'content_type' => 'application/zip']
                : $fixStreaming($raw, $origFilename);
        }

        if ($magic === 'zip_eocd') {
            return ['bytes' => $raw, 'filename' => self::forceExt($origFilename, 'zip'), 'content_type' => 'application/zip'];
        }

        if ($magic === 'gzip') {
            $payload = @gzdecode($raw);
            if ($payload === false) {
                return ['bytes' => $raw, 'filename' => self::forceExt($origFilename, 'gz'), 'content_type' => 'application/gzip'];
            }
            if (substr($payload, 0, 4) === "PK\x03\x04") {
                $hasEOCD = strpos($payload, "PK\x05\x06") !== false;
                return $hasEOCD
                    ? ['bytes' => $payload, 'filename' => self::forceExt($origFilename, 'zip'), 'content_type' => 'application/zip']
                    : $fixStreaming($payload, $origFilename);
            }
            return ['bytes' => $raw, 'filename' => self::forceExt($origFilename, 'gz'), 'content_type' => 'application/gzip'];
        }

        // outro formato
        return ['bytes' => $raw, 'filename' => $origFilename, 'content_type' => 'application/octet-stream'];
    }

    public function revokeGoogle()
    {
        $user = \Auth::user();
        if (!$user || !$user->google_token) {
            return back()->with('error', 'Nenhuma conta Google conectada.');
        }

        $saved = json_decode((string)$user->google_token, true) ?: [];
        $refresh = $saved['refresh_token'] ?? null;
        $access = $saved['access_token'] ?? null;
        $tokenToRevoke = $refresh ?: $access;

        if ($tokenToRevoke) {
            try {
                \Illuminate\Support\Facades\Http::asForm()->post(
                    'https://oauth2.googleapis.com/revoke',
                    ['token' => $tokenToRevoke]
                );
            } catch (\Throwable $e) {
                \Log::warning('Google revoke failed', ['err' => $e->getMessage()]);
            }
        }

        $user->google_token = null;
        $user->save();

        return back()->with('success', 'Conexão com Google Drive revogada.');
    }

    public function debugSniffer(Request $request, string $fileId)
    {
        $heavy = $request->boolean('heavy', false);

        try {
            /** @var NspSnifferService $sniffer */
            $sniffer = app(NspSnifferService::class);
            $meta = $sniffer->peek($fileId, $heavy);
            $rom = $sniffer->romInfo($fileId);
            $entries = $sniffer->debugListPfs0($fileId);

            return response()->json([
                'ok' => true,
                'file_id' => $fileId,
                'heavy' => $heavy,
                'meta' => $meta,
                'rom' => $rom,
                'entries' => $entries,
            ]);
        } catch (\Throwable $e) {
            Log::warning('debugSniffer failed', [
                'file_id' => $fileId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'file_id' => $fileId,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function listDrives(Request $request)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'auth_required'], 401);
        }

        $drive = $this->makeDriveForUserId((int) $user->id);
        if (!$drive) {
            return response()->json(['message' => 'no_google_token_or_refresh_failed'], 401);
        }

        $drives = [];
        try {
            $about = $drive->about->get(['fields' => 'user(displayName,emailAddress)']);
            $drives[] = [
                'id' => 'root',
                'name' => 'Meu Drive',
                'kind' => 'user',
                'owner' => (string) ($about->getUser()?->getDisplayName() ?: ''),
                'email' => (string) ($about->getUser()?->getEmailAddress() ?: ''),
            ];
        } catch (\Throwable) {
            $drives[] = [
                'id' => 'root',
                'name' => 'Meu Drive',
                'kind' => 'user',
                'owner' => '',
                'email' => '',
            ];
        }

        try {
            $shared = $drive->drives->listDrives([
                'pageSize' => 100,
                'useDomainAdminAccess' => false,
            ]);

            foreach ((array) $shared->getDrives() as $sharedDrive) {
                $drives[] = [
                    'id' => (string) $sharedDrive->getId(),
                    'name' => (string) $sharedDrive->getName(),
                    'kind' => 'shared',
                    'owner' => '',
                    'email' => '',
                ];
            }
        } catch (\Throwable) {
            // Shared Drives podem não estar disponíveis para todas as contas.
        }

        return response()->json(['drives' => $drives]);
    }

    public function listFolders(Request $request)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'auth_required'], 401);
        }

        $drive = $this->makeDriveForUserId((int) $user->id);
        if (!$drive) {
            return response()->json(['message' => 'no_google_token_or_refresh_failed'], 401);
        }

        $driveId = trim((string) $request->query('driveId', ''));
        $parent = trim((string) $request->query('parent', 'root'));
        if ($parent === '') {
            $parent = 'root';
        }

        $params = [
            'q' => sprintf("'%s' in parents and mimeType='application/vnd.google-apps.folder' and trashed=false", addslashes($parent)),
            'fields' => 'files(id,name,modifiedTime),nextPageToken',
            'pageSize' => 200,
            'orderBy' => 'name_natural',
            'supportsAllDrives' => true,
            'includeItemsFromAllDrives' => true,
        ];

        if ($driveId !== '' && $driveId !== 'root') {
            $params['driveId'] = $driveId;
            $params['corpora'] = 'drive';
        }

        $items = [];
        try {
            $resp = $drive->files->listFiles($params);
            foreach ((array) $resp->getFiles() as $folder) {
                $items[] = [
                    'id' => (string) $folder->getId(),
                    'name' => (string) $folder->getName(),
                    'modified_at' => (string) $folder->getModifiedTime(),
                ];
            }
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'google_api_error',
                'error' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'folders' => $items,
            'drive_id' => $driveId !== '' ? $driveId : 'root',
            'parent' => $parent,
        ]);
    }

    public function listUserFolders(Request $request)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'auth_required'], 401);
        }

        $folders = GameFolder::query()
            ->where('user_id', (int) $user->id)
            ->orderByDesc('id')
            ->get(['id', 'driveid', 'folderid', 'name', 'description', 'created_at', 'updated_at']);

        return response()->json([
            'folders' => $folders,
        ]);
    }

    public function deleteUserFolder(Request $request, string $folderId)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'auth_required'], 401);
        }

        $deleted = GameFolder::query()
            ->where('user_id', (int) $user->id)
            ->where(function ($query) use ($folderId) {
                $query->where('id', $folderId)
                    ->orWhere('folderid', $folderId);
            })
            ->delete();

        if ($deleted < 1) {
            return response()->json(['message' => 'folder_not_found'], 404);
        }

        return response()->json(['ok' => true]);
    }

    public function processFolder(Request $request)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        $folderId = trim((string) ($request->input('folderId') ?? $request->input('folder_id') ?? $request->input('id') ?? ''));
        if ($folderId === '') {
            return response()->json(['message' => 'folder_id_required'], 422);
        }

        return $this->enqueueFolderFiles($folderId);
    }

    private function ensureCacheAndQueueFallback(): void
    {
        try {
            Cache::put('npshop:health:cache', 1, now()->addMinutes(1));
        } catch (\Throwable $e) {
            Log::warning('Cache unavailable while preparing Google folder import', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function listFolderFilesRecursive(\Google\Service\Drive $drive, string $rootFolderId): array
    {
        $allowed = ['nsp', 'nsz', 'xci', 'xcz'];
        $files = [];
        $stack = [$rootFolderId];
        $seenFolders = [];

        while (!empty($stack)) {
            $folderId = array_pop($stack);
            if (isset($seenFolders[$folderId])) {
                continue;
            }
            $seenFolders[$folderId] = true;

            $pageToken = null;
            do {
                $params = [
                    'q' => sprintf("'%s' in parents and trashed=false", addslashes($folderId)),
                    'fields' => 'nextPageToken,files(id,name,mimeType,size)',
                    'pageSize' => 500,
                    'supportsAllDrives' => true,
                    'includeItemsFromAllDrives' => true,
                ];

                if ($pageToken) {
                    $params['pageToken'] = $pageToken;
                }

                $resp = $drive->files->listFiles($params);

                foreach ((array) $resp->getFiles() as $entry) {
                    $mime = (string) $entry->getMimeType();
                    if ($mime === 'application/vnd.google-apps.folder') {
                        $stack[] = (string) $entry->getId();
                        continue;
                    }

                    $name = (string) $entry->getName();
                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowed, true)) {
                        continue;
                    }

                    $files[] = (string) $entry->getId();
                }

                $pageToken = $resp->getNextPageToken();
            } while ($pageToken);
        }

        return array_values(array_unique($files));
    }

    public function enqueueFolderFiles(string $folderId)
    {
        if ($disabled = $this->gameImportDisabledResponse(request())) {
            return $disabled;
        }

        $this->ensureCacheAndQueueFallback();

        $user = \Auth::user();
        if (!$user) return response()->json(['message' => 'auth_required'], 401);

        $drive = $this->makeDriveForUserId($user->id);
        if (!$drive) return response()->json(['message' => 'no_google_token_or_refresh_failed'], 401);

        // (opcional) garantir que a pasta esteja cadastrada localmente
        \App\Models\GameFolder::firstOrCreate([
            'folderid' => $folderId,
            'user_id' => $user->id,
        ]);

        // 1) coleta todos os arquivos permitidos (recursivo)
        $files = $this->listFolderFilesRecursive($drive, $folderId);
        if (empty($files)) {
            return response()->json(['message' => 'Nenhum .nsp/.nsz/.xci/.xcz encontrado.'], 400);
        }

        // 2) cria estado e enfileira reaproveitando o mesmo Job
        $jobId = (string)\Illuminate\Support\Str::uuid();
        $key = "npshop:job:$jobId";

        \Cache::put($key, [
            'status' => 'queued',
            'total' => count($files),
            'idx' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => null,
            'errors' => [],
            'user_id' => $user->id,
            'started_at' => now()->toIso8601String(),
            'finished_at' => null,
        ], now()->addHours(6));

        try {
            $resp = response()->json(['job_id' => $jobId], 200);

            if (function_exists('fastcgi_finish_request')) {
                $resp->send();
                fastcgi_finish_request();
            } else {
                $content = $resp->getContent();
                if (!headers_sent()) {
                    header('Content-Type: application/json');
                    header('Content-Length: ' . strlen($content));
                    header('Connection: close');
                    http_response_code(200);
                }
                echo $content;

                ignore_user_abort(true);
                while (ob_get_level() > 0) ob_end_flush();
                flush();
            }

            try {
                @set_time_limit(0);
                $job = new \App\Jobs\ProcessSelectedFilesJob($jobId, $user->id, $files);
                $job->handle();
            } catch (\Throwable $bjErr) {
                 Log::error("Background job failed manual exec (folder): " . $bjErr->getMessage());
                 $state = \Cache::get($key, []);
                 $state['status'] = 'failed';
                 $state['error'] = $bjErr->getMessage();
                 \Cache::put($key, $state, now()->addHours(6));
            }
            exit;
        } catch (\Throwable $e) {
            if (headers_sent()) exit;
            return response()->json(['job_id' => $jobId], 200);
        }
    }

    // GoogleDriveController.php (adicione no controller)
    public function pickerConfig()
    {
        if ($disabled = $this->gameImportDisabledResponse(request())) {
            return $disabled;
        }

        $user = \Auth::user();
        if (!$user) return response()->json(['error' => 'auth'], 401);

        $token = $this->ensureBearerFor($user);
        if (!$token) return response()->json(['error' => 'no_google_token'], 401);

        return response()->json([
            'apiKey' => (string) config('services.google.picker_api_key', ''),
            'clientId' => (string) config('services.google.client_id', ''),
            'accessToken' => $token,
            'scopes' => ['https://www.googleapis.com/auth/drive.file'],
        ]);
    }



    /**
     * Kill-switch da importação de jogos (config/features.php).
     *
     * Devolve resposta quando o import está desligado, ou null para seguir o
     * fluxo normal. Só os gatilhos de import chamam isto — os métodos de acesso
     * a arquivo (ensureBearerFor e afins) continuam livres, porque os saves na
     * nuvem dependem deles.
     */
    private function gameImportDisabledResponse(Request $request)
    {
        if (config('features.game_import_enabled')) {
            return null;
        }

        $message = __('A importação de jogos foi desativada. O catálogo agora é servido por torrent.');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['error' => 'game_import_disabled', 'message' => $message], 410);
        }

        return redirect()->back()->withErrors(['game_import' => $message]);
    }
}
