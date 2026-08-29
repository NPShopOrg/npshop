<?php

namespace App\Http\Controllers;

use App\Models\DeviceCode;
use App\Models\ConsoleState;
use App\Models\Save;

// seu model existente
use App\Models\User;
use App\Services\DeviceAuth;
use App\Services\SaveRetentionSanitizerService;
use App\Services\SaveProgressManager;
use App\Services\SwitchSaveIntake;
use Google\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;
use ZipArchive;

class SaveUploadController extends Controller
{
    private const BLOCKED_GAME_IMAGE_HASHES = [
        // Placeholder padrão do NPShop
        '170fe4bfb88f9f913d2f16c8a4a647c4eb451eaacf4e873c6be2883cb03aa091',
        // Logos/placeholders já detectados no cache local
        'cede7893219f98e73ffbcc6dee76a68cf736093b5bd363f9eab0a537c7f09588',
        'a5fd8698cfbbd61ab4fd4ce2698fc5dcab4862436d84da0ab11325cae4480f54',
    ];

    public function __construct(
        private DeviceAuth $deviceAuth,
        private SaveProgressManager $saveProgressManager,
        private SaveRetentionSanitizerService $saveRetentionSanitizer
    )
    {
    }

    public function upload(Request $req)
    {
        // ============================================================
        // EXCLUSIVO HOMEBREW NPShopSwitch
        // ============================================================

        // ------------------------------------------------------------
        // DEVICE AUTH (obrigatório)
        // ------------------------------------------------------------
        $deviceId = strtoupper((string)$req->header('X-Device-ID', ''));
        if (!$deviceId) {
            return response()->json(['error' => 'missing_device_id'], 400);
        }

        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        // ------------------------------------------------------------
        // CLOUD OBRIGATORIO (sem persistencia local)
        // ------------------------------------------------------------
        $user = $auth['user'] ?? null;
        if (!$user) {
            return response()->json(['error' => 'device_user_not_found'], 403);
        }
        $userId = (int)$user->id;

        // ------------------------------------------------------------
        // APENAS MULTIPART (WAF SAFE)
        // ------------------------------------------------------------
        if (!$req->hasFile('file')) {
            return response()->json([
                'error' => 'multipart_required',
                'hint' => 'NPShopSwitch deve enviar multipart/form-data com campo file'
            ], 415);
        }

        $file = $req->file('file');
        if (!$file->isValid()) {
            return response()->json(['error' => 'invalid_upload'], 422);
        }

        // ------------------------------------------------------------
        // CAMPOS DO HOMEBREW
        // ------------------------------------------------------------
        $programId = strtoupper((string)$req->input('program_id', ''));
        $accountUid = strtoupper((string)$req->input('account_uid', ''));
        $gameName = (string)$req->input('game_name', 'Unknown');
        $timestamp = (string)$req->input('timestamp', '');

        if (!$programId || !preg_match('/^[0-9A-F]{16}$/', $programId)) {
            return response()->json(['error' => 'invalid_program_id'], 400);
        }

        if (!$accountUid || !preg_match('/^[0-9A-F]{32}$/', $accountUid)) {
            return response()->json(['error' => 'invalid_account_uid'], 400);
        }

        $ts = $timestamp ? Carbon::parse($timestamp) : Carbon::now();

        // ------------------------------------------------------------
        // LÊ ZIP
        // ------------------------------------------------------------
        $bytes = file_get_contents($file->getRealPath());
        if (!$bytes || strlen($bytes) < 128) {
            return response()->json(['error' => 'empty_or_small_zip'], 422);
        }

        // ------------------------------------------------------------
        // NORMALIZA ZIP (segurança)
        // ------------------------------------------------------------
        $norm = \App\Http\Controllers\GoogleDriveController::normalizeUploadedZip(
            $bytes,
            $file->getClientOriginalName()
        );

        $bytes = $norm['bytes'];
        $finalName = $norm['filename'];
        $finalCtype = $norm['content_type'];

        // ------------------------------------------------------------
        // ABRE ZIP
        // ------------------------------------------------------------
        $tmp = tempnam(sys_get_temp_dir(), 'nps_save_');
        file_put_contents($tmp, $bytes);

        $zip = new \ZipArchive();
        if ($zip->open($tmp) !== true) {
            @unlink($tmp);
            return response()->json(['error' => 'invalid_zip'], 422);
        }

        // ------------------------------------------------------------
        // .save_meta (AUTORIDADE MÁXIMA)
        // ------------------------------------------------------------
        $metaIndex = $zip->locateName('.save_meta', \ZipArchive::FL_NOCASE);
        if ($metaIndex === false) {
            $zip->close();
            @unlink($tmp);
            return response()->json([
                'error' => 'missing_save_meta',
                'hint' => 'NPShopSwitch sempre envia .save_meta'
            ], 422);
        }

        $metaRaw = $zip->getFromIndex($metaIndex);

        // ------------------------------------------------------------
        // ICON (opcional)
        // ------------------------------------------------------------
        $iconIndex = $zip->locateName('icon.jpg', \ZipArchive::FL_NOCASE);
        $iconData = null;

        if ($iconIndex !== false) {
            $iconData = $zip->getFromIndex($iconIndex);
        }

        $zip->close();
        @unlink($tmp);


        if (!$metaRaw || strlen($metaRaw) < 80) {
            return response()->json(['error' => 'invalid_save_meta'], 422);
        }

        // ------------------------------------------------------------
        // PARSE BINÁRIO
        // ------------------------------------------------------------
        $meta = unpack(
            'Vmagic/' .
            'Vrevision/' .
            'Papplication_id/' .
            'Puid_low/' .
            'Puid_high/' .
            'Psave_data_size/' .
            'Pjournal_size/' .
            'Csave_data_type/' .
            'Csave_data_rank/' .
            'vsave_data_index/' .
            'Powner_id/' .
            'Ptimestamp/' .
            'Vspace_id/' .
            'a16reserved',
            $metaRaw
        );

        if (($meta['magic'] ?? 0) !== 0x53415645) {
            return response()->json(['error' => 'bad_save_magic'], 422);
        }

        if (($meta['revision'] ?? 0) !== 1) {
            return response()->json(['error' => 'unsupported_save_revision'], 422);
        }

        // ------------------------------------------------------------
        // VALIDAÇÃO CRUZADA (ANTI-FRAUDE)
        // ------------------------------------------------------------
        $metaProgramId = strtoupper(sprintf('%016X', $meta['application_id']));
        if ($metaProgramId !== $programId) {
            return response()->json([
                'error' => 'program_id_mismatch',
                'zip' => $metaProgramId,
                'req' => $programId
            ], 409);
        }

        $metaUid = sprintf('%016X%016X', $meta['uid_high'], $meta['uid_low'] ?? 0);
        if ($metaUid !== $accountUid) {
            return response()->json([
                'error' => 'account_uid_mismatch',
                'zip' => $metaUid,
                'req' => $accountUid
            ], 409);
        }

        // ------------------------------------------------------------
        // STORAGE (SEM COPIA LOCAL)
        // ------------------------------------------------------------
        $folder = sprintf('users/%d/%s/%s', $userId, $programId, $ts->format('Ymd_His'));
        $path = $folder . '/' . $finalName;
        $size = strlen($bytes);
        $progress = $this->saveProgressManager->analyzeZip($bytes, $finalName, [
            'title_id' => $programId,
            'account_uid' => $accountUid,
        ]);

        // ------------------------------------------------------------
        // DATABASE
        // ------------------------------------------------------------
        // Use the user authenticated by DeviceAuth to ensure correct ownership

        if (is_string($iconData) && $iconData !== '') {
            $this->persistGameImageFromSaveIcon($programId, $iconData);
        }

        // ------------------------------------------------------------
        // CLOUD (OBRIGATORIO NO PROVIDER ESCOLHIDO)
        // ------------------------------------------------------------
        $preferredProvider = strtolower((string)($user->save_storage_provider ?? 'google'));
        $preferredProvider = $preferredProvider === 'onedrive' ? 'onedrive' : 'google';
        $cloudFileId = null;
        $cloudPath = null;
        $cloudProvider = $preferredProvider;
        $pathParts = ['NPShop', 'Saves', 'users', (string)$userId, $programId, $ts->format('Ymd_His')];

        try {
            if ($preferredProvider === 'google') {
                if (empty($user->google_token)) {
                    return response()->json(['error' => 'google_not_connected', 'message' => 'Conecte o Google Drive para salvar.'], 422);
                }

                $gctl = app(\App\Http\Controllers\GoogleDriveController::class);
                $driveInfo = $gctl->driveUploadBytesForUser(
                    $user->id,
                    $bytes,
                    $finalName,
                    $finalCtype,
                    $pathParts
                );
                $cloudFileId = (string)($driveInfo['id'] ?? '');
                $cloudPath = implode('/', [...$pathParts, $finalName]);
            } else {
                if (empty($user->onedrive_token)) {
                    return response()->json(['error' => 'onedrive_not_connected', 'message' => 'Conecte o OneDrive para salvar.'], 422);
                }

                $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
                $driveInfo = $onedriveCtl->onedriveUploadBytesForUser(
                    $user->id,
                    $bytes,
                    $finalName,
                    $pathParts
                );
                $cloudFileId = (string)($driveInfo['id'] ?? '');
                $cloudPath = (string)($driveInfo['path'] ?? implode('/', [...$pathParts, $finalName]));
            }
        } catch (\Throwable $e) {
            \Log::warning('HB cloud upload failed', [
                'provider' => $preferredProvider,
                'user_id' => $user->id,
                'err' => $e->getMessage(),
            ]);
        }

        if ($cloudFileId === '') {
            return response()->json([
                'error' => 'cloud_upload_required',
                'provider' => $preferredProvider,
                'message' => 'Falha ao enviar para a nuvem. O save nao foi salvo localmente.',
            ], 503);
        }

        $cloudStatus = 'uploaded';
        $classification = $this->classifyIncomingSave(
            $userId,
            $programId,
            $accountUid,
            hash('sha256', $bytes),
            (int)$size,
            $progress['progress_percent'] ?? null,
            $cloudFileId ? $cloudProvider : null,
            $progress['parsed_format'] ?? null,
            $progress['parsed_stats'] ?? []
        );
        $parsedStats = $this->mergeParsedStatsWithClassification(
            $progress['parsed_stats'] ?? [],
            $classification
        );

        $row = \App\Models\Save::create([
            'user_id' => $userId,
            'device_id' => $deviceId,
            'title_id' => $programId,
            'slot_name' => $accountUid,
            'game_name' => $gameName ?: 'Unknown',
            'path' => $path,
            'gdrive_file_id' => $cloudFileId,
            'gdrive_path' => $cloudPath,
            'storage_provider' => $cloudProvider,
            'size_bytes' => $size,
            'sha256' => hash('sha256', $bytes),
            'content_type' => $finalCtype,
            'save_data_size' => $meta['save_data_size'],
            'journal_size' => $meta['journal_size'],
            'save_data_type' => $meta['save_data_type'],
            'save_data_rank' => $meta['save_data_rank'],
            'save_data_index' => $meta['save_data_index'],
            'owner_id' => $meta['owner_id'],
            'save_space_id' => $meta['space_id'],
            'save_revision' => $meta['revision'],
            'save_timestamp' => $this->parseTimestamp($meta['timestamp']),
            'parsed_format' => $progress['parsed_format'] ?? null,
            'parsed_tools' => $progress['parsed_tools'] ?? [],
            'parsed_profiles' => $progress['parsed_profiles'] ?? [],
            'parsed_stats' => $parsedStats,
            'progress_percent' => $progress['progress_percent'] ?? null,
            'progress_updated_at' => now(),
        ]);

        $this->saveRetentionSanitizer->sanitizeForUserTitle($user, $programId);

        return response()->json([
            'ok' => true,
            'accepted' => 'npshop_switch',
            'id' => $row->id,
            'program' => $programId,
            'account' => $accountUid,
            'filename' => $finalName,
            'size' => $size,
            'progress_percent' => $progress['progress_percent'] ?? null,
            'classification' => $classification,
            'cloud_sync' => $cloudStatus,
            'cloud_provider' => $cloudFileId ? $cloudProvider : null,
        ], 201);
    }

    public function saveUpload(Request $req)
    {
        // Compat route: if request comes from HB device, use HB flow.
        if ((string)$req->header('X-Device-ID', '') !== '') {
            return $this->upload($req);
        }

        return $this->uploadSmartWeb($req, app(SwitchSaveIntake::class));
    }

    public function uploadSmartWeb(Request $req, SwitchSaveIntake $intake)
    {
        $user = \Auth::user();
        if (!$user) {
            if ($req->expectsJson()) {
                return response()->json(['error' => 'unauthenticated'], 401);
            }
            return redirect()->route('login');
        }

        $req->validate([
            'file' => ['required', 'file', 'mimetypes:application/zip,application/x-zip-compressed,application/octet-stream', 'max:512000'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'program_id' => ['nullable', 'string', 'max:32'],
            'account_uid' => ['nullable', 'string', 'max:32'],
        ], [
            'file.required' => 'Envie um arquivo ZIP.',
            'file.file' => 'Arquivo inválido.',
            'file.mimetypes' => 'Apenas ZIP é aceito.',
            'file.max' => 'ZIP grande demais (máx. 500 MB).',
        ]);

        $uploaded = $req->file('file');
        $origName = $uploaded->getClientOriginalName() ?: 'save.zip';
        $bytesRaw = file_get_contents($uploaded->getRealPath());
        $now = Carbon::now();

        // deviceId como no console (com sanitização para path)
        $deviceId = strtoupper((string)(
        $req->input('device_id')
            ?: optional(
            DeviceCode::where('user_id', $user->id)
                ->where('status', 'approved')
                ->latest()
                ->first()
        )->device_id
            ?: 'UNKNOWNDEVICE'
        ));
        $deviceId = preg_replace('/[^A-Z0-9_\-]/', '_', $deviceId ?? 'UNKNOWNDEVICE');

        // Normaliza arquivo (como no console)
        $origSanitized = (string)Str::of($origName)->replaceMatches('/[^A-Za-z0-9_\.\-]/', '_');
        $norm = \App\Http\Controllers\GoogleDriveController::normalizeUploadedZip($bytesRaw, $origSanitized);
        $bytes = $norm['bytes'];
        $finalName = $norm['filename'];
        $finalCtype = $norm['content_type'];

        // Inferência primária (seu intake, já no ZIP normalizado)
        $profile = $intake->inferFromZipBytes($bytes, $finalName);

        // Ícone (opcional, como no console)
        $iconData = null;
        $zipTmp = tempnam(sys_get_temp_dir(), 'nps_icon_');
        file_put_contents($zipTmp, $bytes);
        $z = new \ZipArchive();
        if ($z->open($zipTmp) === true) {
            $idx = $z->locateName('icon.jpg', \ZipArchive::FL_NOCASE);
            if ($idx !== false) $iconData = $z->getFromIndex($idx);
            $z->close();
        }
        @unlink($zipTmp);

        // TitleID: profile -> program_id do request -> heurística completa (inclui .nx_save_meta.bin)
        $titleId = strtoupper((string)($profile['title_id'] ?? ''));
        if (!$titleId) {
            $titleId = strtoupper((string)$req->input('program_id', ''));
            if (!$titleId) {
                $titleId = $this->inferTitleIdFromZipBytes($bytes) ?? '';
            }
        }
        if ($titleId && !preg_match('/^0100[0-9A-F]{12}$/', $titleId)) {
            $titleId = '';
        }

        // account_uid unificado com console (sem "web") + sanitização
        $accountUid = (string)($req->input('account_uid') ?? ($profile['account_uid'] ?? 'unknown'));
        $accountUid = preg_replace('/[^A-Za-z0-9_\-]/', '_', $accountUid ?: 'unknown');

        // game_name
        $gameName = $profile['game_name'] ?? null;
        if (!$gameName && $titleId) {
            $row = \DB::table('games')
                ->where('user_id', $user->id)
                ->where('titleid', $titleId)
                ->first();
            if ($row && !empty($row->name)) {
                $gameName = $row->name;
            }
        }
        $gameName = $gameName ?: 'Unknown';

        $sha256 = hash('sha256', $bytes);

        // ===== Heurísticas e Validação =====
        $zipIndex = $this->zipEnumerateEntries($bytes);
        $detectedProfiles = $this->inferProfilesFromZipIndex($zipIndex, $titleId ?: null);
        $tools = $this->detectToolsFromZipIndex($zipIndex);

        // Validação: Se não temos TitleID => Rejeita
        // O banco de dados exige title_id, e sem ele o save fica órfão.
        if (empty($titleId)) {
            $msg = 'Não foi possível identificar o jogo (Title ID). Renomeie o arquivo para incluir o ID entre colchetes (ex: Nome [0100XXXXXXXXXXXX].zip) ou envie um arquivo gerado por JKSV/Checkpoint.';
            if ($req->expectsJson()) {
                return response()->json(['error' => 'missing_title_id', 'message' => $msg], 422);
            }
            return redirect()->back()->withErrors(['file' => $msg])->withInput();
        }

        // Caminho sintetico (sem copia local)
        $folder = sprintf('users/%d/%s/%s', $user->id, $titleId ?: 'UNKNOWN', $now->format('Ymd_His'));
        $full = $folder . '/' . $finalName;
        $size = strlen($bytes);

        // Integracao Cloud obrigatoria no provider escolhido
        $cloudFileId = null;
        $cloudPath = null;
        $cloudProvider = strtolower((string)($user->save_storage_provider ?? 'google'));
        $cloudProvider = $cloudProvider === 'onedrive' ? 'onedrive' : 'google';
        $pathParts = ['NPShop', 'Saves', 'users', (string)$user->id, $titleId ?: 'UNKNOWN', $now->format('Ymd_His')];

        $driveInfo = null;
        try {
            if ($cloudProvider === 'onedrive') {
                if (empty($user->onedrive_token)) {
                    $msg = 'Conecte o OneDrive para salvar.';
                    if ($req->expectsJson()) {
                        return response()->json(['error' => 'onedrive_not_connected', 'message' => $msg], 422);
                    }
                    return redirect()->back()->withErrors(['file' => $msg])->withInput();
                }

                $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
                $driveInfo = $onedriveCtl->onedriveUploadBytesForUser(
                    $user->id,
                    $bytes,
                    $finalName,
                    $pathParts
                );
                $cloudFileId = $driveInfo['id'] ?? null;
                $cloudPath = $driveInfo['path'] ?? implode('/', [...$pathParts, $finalName]);
            } else {
                if (empty($user->google_token)) {
                    $msg = 'Conecte o Google Drive para salvar.';
                    if ($req->expectsJson()) {
                        return response()->json(['error' => 'google_not_connected', 'message' => $msg], 422);
                    }
                    return redirect()->back()->withErrors(['file' => $msg])->withInput();
                }

                $gctl = app(\App\Http\Controllers\GoogleDriveController::class);
                $driveInfo = $gctl->driveUploadBytesForUser(
                    $user->id,
                    $bytes,
                    $finalName,
                    $finalCtype,
                    $pathParts
                );
                $cloudFileId = $driveInfo['id'] ?? null;
                $cloudPath = implode('/', [...$pathParts, $finalName]);
            }
        } catch (\Throwable $e) {
            \Log::warning('Cloud upload failed (web save)', ['provider' => $cloudProvider, 'err' => $e->getMessage()]);
        }

        if (empty($cloudFileId)) {
            $msg = 'Falha ao enviar para a nuvem. O save nao foi salvo localmente.';
            if ($req->expectsJson()) {
                return response()->json([
                    'error' => 'cloud_upload_required',
                    'provider' => $cloudProvider,
                    'message' => $msg,
                ], 503);
            }
            return redirect()->back()->withErrors(['file' => $msg])->withInput();
        }


        // ===== Heurísticas já calculadas acima =====
        // $zipIndex, $detectedProfiles, $tools já existem
        $progress = $this->saveProgressManager->analyzeZip($bytes, $finalName, [
            'title_id' => $titleId ?: null,
            'account_uid' => $accountUid,
            'profiles' => $detectedProfiles,
        ]);
        $classification = $this->classifyIncomingSave(
            (int)$user->id,
            (string)$titleId,
            (string)$accountUid,
            (string)$sha256,
            (int)$size,
            $progress['progress_percent'] ?? null,
            $cloudFileId ? $cloudProvider : null,
            $progress['parsed_format'] ?? ($profile['format'] ?? null),
            $progress['parsed_stats'] ?? []
        );
        $parsedStats = $this->mergeParsedStatsWithClassification(
            $progress['parsed_stats'] ?? [],
            $classification
        );

        // DB
        $row = Save::create([
            'user_id' => $user->id,
            'device_id' => $deviceId,
            'title_id' => $titleId ?: null,
            'slot_name' => $accountUid,
            'game_name' => $gameName,
            'path' => $full,
            'size_bytes' => $size,
            'sha256' => $sha256,
            'gdrive_file_id' => $cloudFileId,
            'gdrive_path' => $cloudPath,
            'storage_provider' => $cloudProvider,
            'content_type' => $finalCtype,
            'parsed_format' => $progress['parsed_format'] ?? ($profile['format'] ?? null),
            'parsed_tools' => $progress['parsed_tools'] ?? array_keys(array_filter($tools)),
            'parsed_profiles' => $progress['parsed_profiles'] ?? $detectedProfiles,
            'parsed_stats' => $parsedStats,
            'progress_percent' => $progress['progress_percent'] ?? null,
            'progress_updated_at' => now(),
        ]);

        // Se tiver .save_meta, popula campos técnicos
        if (isset($profile['meta'])) {
            $m = $profile['meta'];
            $row->update([
                'save_data_size' => $m['save_data_size'] ?? 0,
                'journal_size' => $m['journal_size'] ?? 0,
                'save_data_type' => $m['save_data_type'] ?? 0,
                'save_data_rank' => $m['save_data_rank'] ?? 0,
                'save_data_index' => $m['save_data_index'] ?? 0,
                'owner_id' => $m['owner_id'] ?? 0,
                'save_space_id' => $m['space_id'] ?? 0,
                'save_revision' => $m['revision'] ?? 0,
                'save_timestamp' => $this->parseTimestamp($m['timestamp'] ?? 0),
            ]);
        }

        $this->saveRetentionSanitizer->sanitizeForUserTitle($user, (string) $titleId);

        if ($req->expectsJson()) {
            return response()->json([
                'ok' => true,
                'accepted' => 'smart_file_web',
                'id' => $row->id,
                'device_id' => $deviceId,
                'program' => $titleId ?: null,
                'account' => $accountUid,
                'filename' => $finalName,
                'size' => $size,
                'sha256' => $sha256,
                'path' => $full,
                'drive' => $driveInfo ? [
                    'file_id' => ($driveInfo['id'] ?? null),
                    'folder_id' => ($driveInfo['folder_id'] ?? null),
                ] : null,
                'cloud_sync' => 'uploaded',
                'cloud_provider' => $cloudProvider,
                'classification' => $classification,
                'ctype' => $finalCtype,
                'progress_percent' => $progress['progress_percent'] ?? null,
                'inferred' => [
                    'format' => $profile['format'] ?? null,
                    'game_name' => $gameName,
                    'profiles' => $detectedProfiles, // permite mapear para outra conta
                    'tools' => $tools,            // checkpoint/jksv/dbi
                ],
                'notes' => $titleId ? null : 'TITLEID não identificado automaticamente; verifique o arquivo.',
            ], 201);
        }

        return redirect()
            ->route('save.index')
            ->with('ok', "Save de {$gameName} (" . ($titleId ?: 'UNKNOWN') . ") enviado com sucesso.");
    }

    public function index(Request $req)
    {
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        $userId = $auth['user']->id ?? null;
        if (!$userId) {
            return response()->json(['error' => 'user_not_found'], 403);
        }

        $q = Save::query()
            ->where('user_id', $userId);

        if ($deviceId = strtoupper((string)$req->query('device_id', ''))) {
            $q->where('device_id', $deviceId);
        }

        if ($pid = $req->query('program_id')) $q->where('title_id', strtoupper($pid));

        $q->orderByDesc('id');
        $page = $q->paginate(25);
        $rows = $page->getCollection();
        $ctx = $this->buildSaveContextMaps((int)$userId, $rows);

        $page->setCollection($rows->map(function ($row) use ($ctx) {
            return [
                'id' => $row->id,
                'user_id' => (int)$row->user_id,
                'device_id' => (string)($row->device_id ?? ''),
                'title_id' => (string)($row->title_id ?? ''),
                'game_name' => (string)($row->game_name ?? ''),
                'slot_name' => (string)($row->slot_name ?? ''),
                'size_bytes' => (int)($row->size_bytes ?? 0),
                'sha256' => (string)($row->sha256 ?? ''),
                'path' => (string)($row->path ?? ''),
                'gdrive_file_id' => (string)($row->gdrive_file_id ?? ''),
                'gdrive_path' => (string)($row->gdrive_path ?? ''),
                'storage_provider' => (string)($row->storage_provider ?? ''),
                'created_at' => (string)($row->created_at ?? ''),
                'updated_at' => (string)($row->updated_at ?? ''),
                'profile' => $this->resolveSaveProfileMeta(
                    $row,
                    $ctx['profilesByDevice'],
                    $ctx['profilesGlobal']
                ),
                'device' => $this->resolveSaveDeviceMeta(
                    $row,
                    $ctx['consoleStatesByDevice'],
                    $ctx['deviceCodesByDevice']
                ),
            ];
        }));

        return response()->json($page);
    }

    public function downloadLatest(Request $req)
    {
        $cleanupPaths = [];
        try {
            // =====================================================
            // 1) AUTH: resolve usuário dono (nunca por device para selecionar save)
            // =====================================================
            $auth = $this->deviceAuth->check($req, needApproved: true);
            if (!$auth['ok']) {
                return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
            }

            $owner = $auth['user'] ?? null;
            if (!$owner) {
                return response()->json(['error' => 'user_not_found'], 403);
            }

            // =====================================================
            // 2) PARAMS
            // =====================================================
            $programId = strtoupper((string)$req->query('program_id', ''));
            if (!preg_match('/^[0-9A-F]{16}$/', $programId)) {
                return response()->json(['error' => 'invalid_program_id'], 400);
            }

            // =====================================================
            // 3) BUSCA BACKUPS (MAIS RECENTE PRIMEIRO)
            // =====================================================
            // Regra de sincronizacao entre consoles:
            // selecionar por user_id + title_id, sem separar por device/account_uid.
            $baseCandidatesQuery = Save::where('user_id', $owner->id)
                ->where('title_id', $programId);

            $candidates = $baseCandidatesQuery
                ->orderByDesc('id')
                ->get();

            if ($candidates->isEmpty()) {
                return response()
                    ->noContent()
                    ->withHeaders([
                        'X-NPShop-Message' =>
                            'Nenhum backup encontrado para o Title ID ' . $programId,
                        'X-NPShop-Reason' => 'no_backup_available',
                        'Access-Control-Expose-Headers' =>
                            'X-NPShop-Message, X-NPShop-Reason',
                    ]);
            }

            // =====================================================
            // 4) ESCOLHE PRIMEIRA FONTE VÁLIDA
            // =====================================================
            $row = null;
            $src = null;

            $preferredProvider = $owner->save_storage_provider ?? 'google';

            foreach ($candidates as $cand) {
                // 1) Checa disco de saves (fonte primária do backend de console)
                if (!empty($cand->path) && Storage::disk('saves')->exists($cand->path)) {
                    $row = $cand;
                    $src = 'local_saves';
                    break;
                }

                // 2) Checa storage default (cache rápido)
                if (!empty($cand->path) && Storage::exists($cand->path)) {
                    $row = $cand;
                    $src = 'local_default';
                    break;
                }
                
                // 3) Checa disco local explicitamente (fallback se default for S3/Google)
                if (!empty($cand->path) && Storage::disk('local')->exists($cand->path)) {
                    $row = $cand;
                    $src = 'local_explicit';
                    break;
                }

                $provider = $cand->storage_provider ?: 'google';

                // 3) Checa Cloud API
                $foundCloud = false;
                if ($provider === 'onedrive' && !empty($cand->gdrive_file_id)) {
                    $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
                    if ($onedriveCtl->onedriveFileExists($owner->id, $cand->gdrive_file_id)) {
                        $foundCloud = true;
                        $src = 'onedrive';
                    }
                } elseif ($provider === 'google' && !empty($cand->gdrive_file_id)) {
                    $gProvider = app(\App\Services\Storage\GoogleDriveProvider::class);
                    if ($gProvider->fileExists($owner, $cand->gdrive_file_id)) {
                        $foundCloud = true;
                        $src = 'google';
                    }
                }

                if ($foundCloud) {
                    $row = $cand;
                    break;
                }

                // 4) Fallback final local se cloud falhou, sem depender de default disk
                if (!empty($cand->path) && Storage::disk('saves')->exists($cand->path)) {
                    $row = $cand;
                    $src = 'local_saves';
                    break;
                }
                if (!empty($cand->path) && Storage::disk('local')->exists($cand->path)) {
                    $row = $cand;
                    $src = 'local_explicit';
                    break;
                }
            }

            if (!$row) {
                return response()->noContent(); // 204
            }

            // =====================================================
            // 5) ABERTURA + VALIDAÇÕES
            // =====================================================
            if ($src === 'local_saves' || $src === 'local_default' || $src === 'local_explicit') {
                if ($src === 'local_saves') {
                    $fullPath = Storage::disk('saves')->path($row->path);
                } elseif ($src === 'local_explicit') {
                    $fullPath = Storage::disk('local')->path($row->path);
                } else {
                    $fullPath = Storage::path($row->path);
                }

                if (!is_file($fullPath) || !is_readable($fullPath)) {
                    return response()->json(['error' => 'open_failed'], 500);
                }

                $prepared = $this->ensureZipHasSaveMeta($fullPath, $row, true);
                if (!$prepared) {
                    return response()->json(['error' => 'invalid_backup_structure'], 500);
                }
                if (!empty($prepared['cleanup_path'])) {
                    $cleanupPaths[] = $prepared['cleanup_path'];
                }
                $fullPath = $prepared['path'];

                if (!empty($row->sha256)) {
                    $realSha = hash_file('sha256', $src === 'local_saves'
                        ? Storage::disk('saves')->path($row->path)
                        : ($src === 'local_explicit' ? Storage::disk('local')->path($row->path) : Storage::path($row->path)));
                    if (!hash_equals(strtolower($row->sha256), strtolower($realSha))) {
                        return response()->json(['error' => 'corrupted_backup'], 500);
                    }
                }

                $stream = fopen($fullPath, 'rb');
                $size = filesize($fullPath);

            } elseif ($src === 'onedrive') {
                // =====================================================
                // ONEDRIVE
                // =====================================================
                $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
                $stream = $onedriveCtl->getOnedriveFileStream($owner->id, $row->gdrive_file_id);
                $size = $onedriveCtl->getOnedriveFileSize($owner->id, $row->gdrive_file_id);

                if (!$stream || $size <= 0) {
                    return response()->json(['error' => 'open_failed_onedrive'], 500);
                }

                $tmpCloudPath = $this->writeStreamToTempZip($stream, 'nps_od_dl_');
                if (is_resource($stream)) {
                    fclose($stream);
                }
                if (!$tmpCloudPath) {
                    return response()->json(['error' => 'open_failed_onedrive'], 500);
                }
                $cleanupPaths[] = $tmpCloudPath;

                $prepared = $this->ensureZipHasSaveMeta($tmpCloudPath, $row, false);
                if (!$prepared) {
                    return response()->json(['error' => 'invalid_backup_structure'], 500);
                }

                $fullPath = $prepared['path'];
                $stream = fopen($fullPath, 'rb');
                $size = is_file($fullPath) ? (filesize($fullPath) ?: 0) : 0;
                if (!$stream || $size <= 0) {
                    return response()->json(['error' => 'open_failed_onedrive'], 500);
                }
            } else {
                // =====================================================
                // GOOGLE DRIVE
                // =====================================================
                $gProvider = app(\App\Services\Storage\GoogleDriveProvider::class);
                
                if (empty($row->gdrive_file_id)) {
                    return response()->json(['error' => 'missing_gdrive_id'], 500);
                }

                $stream = $gProvider->getFileStream($owner, $row->gdrive_file_id);
                $meta = $gProvider->getFileMeta($owner, $row->gdrive_file_id);
                $size = $meta ? $meta->size : 0;

                if (!$stream || $size <= 0) {
                    // Fallback local caso falhe download do Drive (se existir localmente)
                    if (!empty($row->path) && Storage::disk('saves')->exists($row->path)) {
                        $fullPath = Storage::disk('saves')->path($row->path);
                        $stream = fopen($fullPath, 'rb');
                        $size = filesize($fullPath);
                    } elseif (!empty($row->path) && Storage::disk('local')->exists($row->path)) {
                        $fullPath = Storage::disk('local')->path($row->path);
                        $stream = fopen($fullPath, 'rb');
                        $size = filesize($fullPath);
                    }
                    if (!$stream || $size <= 0) {
                        return response()->json(['error' => 'open_failed_drive'], 500);
                    }
                }

                $tmpCloudPath = $this->writeStreamToTempZip($stream, 'nps_gd_dl_');
                if (is_resource($stream)) {
                    fclose($stream);
                }
                if (!$tmpCloudPath) {
                    return response()->json(['error' => 'open_failed_drive'], 500);
                }
                $cleanupPaths[] = $tmpCloudPath;

                $prepared = $this->ensureZipHasSaveMeta($tmpCloudPath, $row, false);
                if (!$prepared) {
                    return response()->json(['error' => 'invalid_backup_structure'], 500);
                }

                $fullPath = $prepared['path'];
                $stream = fopen($fullPath, 'rb');
                $size = is_file($fullPath) ? (filesize($fullPath) ?: 0) : 0;
                if (!$stream || $size <= 0) {
                    return response()->json(['error' => 'open_failed_drive'], 500);
                }
            }

            // =====================================================
            // 6) HEADERS (HOME BREW SAFE)
            // =====================================================
            $ctx = $this->buildSaveContextMaps((int)$owner->id, collect([$row]));
            $profileMeta = $this->resolveSaveProfileMeta(
                $row,
                $ctx['profilesByDevice'],
                $ctx['profilesGlobal']
            );
            $deviceMeta = $this->resolveSaveDeviceMeta(
                $row,
                $ctx['consoleStatesByDevice'],
                $ctx['deviceCodesByDevice']
            );

            $headers = [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment; filename="latest.zip"',
                'Content-Length' => (string)$size,
                'Content-Encoding' => 'identity',
                'Accept-Ranges' => 'none',

                // Debug / Informativo
                'X-Program-Id' => (string)$row->title_id,
                'X-Account-Uid' => (string)($row->slot_name ?? ''),
                'X-Game-Name' => (string)($row->game_name ?? ''),
                'X-Sha256' => (string)($row->sha256 ?? ''),
                'X-NPShop-Backup' => 'latest',
                'X-NPShop-Format' => 'zip+save_meta',
                'X-Device-Id' => (string)($deviceMeta['id'] ?? ''),
                'X-Device-Friendly' => (string)($deviceMeta['friendly_name'] ?? ''),
                'X-Profile-Uid' => (string)($profileMeta['uid'] ?? ''),
                'X-Profile-Name' => (string)($profileMeta['name'] ?? ''),

                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Expose-Headers' =>
                    'X-Program-Id, X-Account-Uid, X-Game-Name, X-Sha256, X-NPShop-Backup, X-NPShop-Format, X-Device-Id, X-Device-Friendly, X-Profile-Uid, X-Profile-Name',
            ];

            // =====================================================
            // 7) STREAM DOWNLOAD (PURO)
            // =====================================================
            $head = fread($stream, 4);
            $zipSigs = ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"];
            if ($head === false || strlen($head) !== 4 || !in_array($head, $zipSigs, true)) {
                if (is_resource($stream)) {
                    fclose($stream);
                }
                foreach ($cleanupPaths as $cleanupPath) {
                    @unlink($cleanupPath);
                }
                return response()->json(['error' => 'invalid_zip_source'], 500);
            }

            return response()->streamDownload(
                function () use ($stream, $head, $cleanupPaths) {
                    try {
                        echo $head;
                        fpassthru($stream);
                    } finally {
                        if (is_resource($stream)) {
                            fclose($stream);
                        }
                        foreach ($cleanupPaths as $cleanupPath) {
                            @unlink($cleanupPath);
                        }
                    }
                },
                'latest.zip',
                $headers
            );

        } catch (\Throwable $e) {
            foreach ($cleanupPaths as $cleanupPath) {
                @unlink($cleanupPath);
            }
            \Log::error('downloadLatest failed', [
                'msg' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json(['error' => 'internal'], 500);
        }
    }

    public function destroy(Request $req, string $id)
    {
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        $user = $auth['user'] ?? null;
        if (!$user) {
            return response()->json(['error' => 'user_not_found'], 403);
        }

        $row = Save::where('id', $id)->where('user_id', $user->id)->firstOrFail();

        if ($row->path && Storage::disk('saves')->exists($row->path)) {
            Storage::disk('saves')->delete($row->path);
        } elseif ($row->path && Storage::exists($row->path)) {
            Storage::delete($row->path);
        }

        $row->delete();
        return response()->json(['ok' => true]);
    }

    public function listCloudBackups(Request $req)
    {
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        $owner = $auth['user'] ?? null;
        if (!$owner) {
            return response()->json(['error' => 'user_not_found'], 403);
        }
        // ------------------------------------------------------------
        // CAMPOS DO HOMEBREW
        // ------------------------------------------------------------
        $programId = strtoupper((string)$req->query('program_id', $req->input('program_id', '')));
        if (!preg_match('/^[0-9A-F]{16}$/', $programId)) {
            return response()->json(['error' => 'invalid_program_id'], 400);
        }

        $rows = Save::where('title_id', $programId)
            ->where('user_id', $owner->id)
            ->orderByDesc('created_at')
            ->get();

        $ctx = $this->buildSaveContextMaps((int)$owner->id, $rows);

        return response()->json([
            'program_id' => $programId,
            'account_uid_filter_applied' => false,
            'backups' => $rows->map(fn($r) => [
                'id' => $r->id,
                // ISO (Y-m-d): o NRO reformata p/ exibir (dd/mm/yyyy) E ordena por string
                // corretamente (d/m/Y quebrava a ordenação por data no cliente).
                'timestamp' => $r->created_at
                    ? $r->created_at->setTimezone('America/Sao_Paulo')
                        ->format('Y-m-d H:i:s')
                    : null,
                'size' => (int)$r->size_bytes,
                'game' => $r->game_name,
                // rastreabilidade NPHome (ex.: "NPHome: +Mew") p/ a tela de restore; vazio p/ saves normais
                'note' => (string) (data_get($r->parsed_stats, 'note') ?? ''),
                'title_id' => (string) $r->title_id,
                'account_uid' => (string) ($r->slot_name ?? ''),
                'profile' => $this->resolveSaveProfileMeta(
                    $r,
                    $ctx['profilesByDevice'],
                    $ctx['profilesGlobal']
                ),
                'device' => $this->resolveSaveDeviceMeta(
                    $r,
                    $ctx['consoleStatesByDevice'],
                    $ctx['deviceCodesByDevice']
                ),
                'storage_provider' => (string) ($r->storage_provider ?: 'google'),
                'has_cloud_file' => !empty($r->gdrive_file_id),
            ]),
        ]);
    }

    private function buildSaveContextMaps(int $userId, $rows): array
    {
        $collection = collect($rows);
        $deviceIds = $collection
            ->pluck('device_id')
            ->map(fn ($value) => strtoupper(trim((string) $value)))
            ->filter()
            ->unique()
            ->values();

        $consoleStatesByDevice = [];
        $profilesByDevice = [];
        $profilesGlobal = [];
        if ($deviceIds->isNotEmpty()) {
            $states = ConsoleState::query()
                ->where('user_id', $userId)
                ->whereIn(DB::raw('UPPER(device_id)'), $deviceIds->all())
                ->orderByDesc('report_at')
                ->orderByDesc('id')
                ->get(['device_id', 'alias', 'accounts', 'system_metadata', 'report_at']);

            $seenStateDevice = [];
            foreach ($states as $state) {
                $deviceKey = strtoupper(trim((string) $state->device_id));
                if ($deviceKey === '' || isset($seenStateDevice[$deviceKey])) {
                    continue;
                }
                $seenStateDevice[$deviceKey] = true;

                $systemMeta = is_array($state->system_metadata) ? $state->system_metadata : [];
                $consoleStatesByDevice[$deviceKey] = [
                    'alias' => trim((string) ($state->alias ?? '')),
                    'console_name' => trim((string) ($systemMeta['console_name'] ?? '')),
                ];

                $accounts = is_array($state->accounts) ? $state->accounts : [];
                foreach ($accounts as $account) {
                    if (!is_array($account)) {
                        continue;
                    }
                    $uid = $this->normalizeAccountUid((string) ($account['account_uid'] ?? ''));
                    if ($uid === '') {
                        continue;
                    }
                    $nickname = trim((string) ($account['nickname'] ?? ''));
                    $avatar = trim((string) ($account['profile_image_jpeg_b64'] ?? ''));
                    $profile = [
                        'uid' => $uid,
                        'name' => $nickname !== '' ? $nickname : ('Perfil ' . Str::limit($uid, 10, '...')),
                        'avatar' => $avatar !== ''
                            ? (str_starts_with($avatar, 'data:') ? $avatar : 'data:image/jpeg;base64,' . $avatar)
                            : null,
                    ];
                    $profilesByDevice[$deviceKey][$uid] = $profile;
                    if (!isset($profilesGlobal[$uid])) {
                        $profilesGlobal[$uid] = $profile;
                    }
                }
            }
        }

        $deviceCodesByDevice = [];
        if ($deviceIds->isNotEmpty()) {
            $devices = DeviceCode::query()
                ->where('user_id', $userId)
                ->whereIn(DB::raw('UPPER(device_id)'), $deviceIds->all())
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get(['device_id', 'console_name', 'switch_model', 'status', 'created_at']);

            $seenDeviceCode = [];
            foreach ($devices as $device) {
                $deviceKey = strtoupper(trim((string) $device->device_id));
                if ($deviceKey === '' || isset($seenDeviceCode[$deviceKey])) {
                    continue;
                }
                $seenDeviceCode[$deviceKey] = true;
                $deviceCodesByDevice[$deviceKey] = $device;
            }
        }

        return [
            'profilesByDevice' => $profilesByDevice,
            'profilesGlobal' => $profilesGlobal,
            'consoleStatesByDevice' => $consoleStatesByDevice,
            'deviceCodesByDevice' => $deviceCodesByDevice,
        ];
    }

    private function normalizeAccountUid(?string $value): string
    {
        return strtoupper(preg_replace('/[^A-F0-9]/', '', (string) $value));
    }

    private function resolveSaveProfileMeta(Save $save, array $profilesByDevice, array $profilesGlobal): array
    {
        $slotRaw = trim((string) ($save->slot_name ?? ''));
        $slotUid = $this->normalizeAccountUid($slotRaw);
        $deviceKey = strtoupper(trim((string) ($save->device_id ?? '')));

        if ($slotUid !== '' && $deviceKey !== '' && isset($profilesByDevice[$deviceKey][$slotUid])) {
            $profile = $profilesByDevice[$deviceKey][$slotUid];
            return [
                'uid' => $slotUid,
                'name' => (string) ($profile['name'] ?? ''),
                'avatar' => $profile['avatar'] ?? null,
                'source' => 'console_state_device',
            ];
        }

        if ($slotUid !== '' && isset($profilesGlobal[$slotUid])) {
            $profile = $profilesGlobal[$slotUid];
            return [
                'uid' => $slotUid,
                'name' => (string) ($profile['name'] ?? ''),
                'avatar' => $profile['avatar'] ?? null,
                'source' => 'console_state_global',
            ];
        }

        $parsedProfiles = is_array($save->parsed_profiles) ? $save->parsed_profiles : [];
        foreach ($parsedProfiles as $profileName) {
            $name = trim((string) $profileName);
            if ($name !== '') {
                return [
                    'uid' => $slotUid !== '' ? $slotUid : null,
                    'name' => $name,
                    'avatar' => null,
                    'source' => 'parsed_profiles',
                ];
            }
        }

        return [
            'uid' => $slotUid !== '' ? $slotUid : ($slotRaw !== '' ? strtoupper($slotRaw) : null),
            'name' => null,
            'avatar' => null,
            'source' => 'unknown',
        ];
    }

    private function resolveSaveDeviceMeta(Save $save, array $consoleStatesByDevice, array $deviceCodesByDevice): array
    {
        $deviceKey = strtoupper(trim((string) ($save->device_id ?? '')));
        $state = $consoleStatesByDevice[$deviceKey] ?? null;
        $device = $deviceCodesByDevice[$deviceKey] ?? null;

        $alias = trim((string) ($state['alias'] ?? ''));
        $stateConsoleName = trim((string) ($state['console_name'] ?? ''));
        $deviceConsoleName = trim((string) ($device?->console_name ?? ''));
        $switchModel = trim((string) ($device?->switch_model ?? ''));

        $friendly = $alias;
        if ($friendly === '') {
            $friendly = $stateConsoleName !== '' ? $stateConsoleName : $deviceConsoleName;
        }
        if ($friendly === '' && $switchModel !== '') {
            $friendly = $switchModel;
        }
        if ($friendly === '' && $deviceKey !== '') {
            $friendly = 'Console ' . Str::limit($deviceKey, 12, '...');
        }

        return [
            'id' => $deviceKey !== '' ? $deviceKey : null,
            'friendly_name' => $friendly !== '' ? $friendly : null,
            'alias' => $alias !== '' ? $alias : null,
            'console_name' => $stateConsoleName !== '' ? $stateConsoleName : ($deviceConsoleName !== '' ? $deviceConsoleName : null),
            'switch_model' => $switchModel !== '' ? $switchModel : null,
        ];
    }

    public function downloadById(Request $req, string $id)
    {
        $cleanupPaths = [];
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        $user = $auth['user'] ?? null;
        if (!$user) {
            return response()->json(['error' => 'user_not_found'], 403);
        }

        // Escopo de acesso sempre por usuário autenticado, nunca por device.
        $row = Save::where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$row) {
            return response()->noContent(); // 204
        }

        // =====================================================
        // ESCOLHE FONTE (LOCAL vs CLOUD)
        // =====================================================
        $src = null;
        
        // 1) Local (Cache/Upload recente)
        // Check 'saves' disk first (primary location for uploads)
        if (!empty($row->path)) {
            if (\Storage::disk('saves')->exists($row->path)) {
                $src = 'local_saves';
            } elseif (\Storage::exists($row->path)) {
                // Fallback: check default disk
                $src = 'local_default';
            }
        }

        // 2) OneDrive
        if (!$src && $row->storage_provider === 'onedrive' && !empty($row->gdrive_file_id)) {
            $src = 'onedrive';
        }
        // 3) Google Drive (padrão antigo ou explícito)
        elseif (!$src && ($row->storage_provider === 'google' || empty($row->storage_provider)) && !empty($row->gdrive_file_id)) {
            $src = 'google';
        }

        if (!$src) {
            \Log::warning('downloadById: File not found source', [
                'id' => $id,
                'path' => $row->path,
                'provider' => $row->storage_provider,
                'gdrive_id' => $row->gdrive_file_id
            ]);
            return response()->json(['error' => 'file_not_found_anywhere'], 404);
        }

        try {
            $stream = null;
            $size = 0;
            $fullPath = null;

            if ($src === 'local_saves') {
                $fullPath = \Storage::disk('saves')->path($row->path);
            } elseif ($src === 'local_default') {
                $fullPath = \Storage::path($row->path);
            } elseif ($src === 'onedrive') {
                $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
                
                if (!$onedriveCtl->onedriveFileExists($user->id, $row->gdrive_file_id)) {
                     \Log::warning('downloadById: OneDrive file missing', ['id' => $row->gdrive_file_id]);
                     return response()->json(['error' => 'file_not_found_onedrive'], 404);
                }

                $stream = $onedriveCtl->getOnedriveFileStream($user->id, $row->gdrive_file_id);
                $size = $onedriveCtl->getOnedriveFileSize($user->id, $row->gdrive_file_id);
                if (!$stream || $size <= 0) {
                    return response()->json(['error' => 'stream_open_failed'], 500);
                }

                $tmpCloudPath = $this->writeStreamToTempZip($stream, 'nps_od_bid_');
                if (is_resource($stream)) {
                    fclose($stream);
                }
                if (!$tmpCloudPath) {
                    return response()->json(['error' => 'stream_open_failed'], 500);
                }
                $cleanupPaths[] = $tmpCloudPath;
                $fullPath = $tmpCloudPath;

            } else { // google
                $gProvider = app(\App\Services\Storage\GoogleDriveProvider::class);
                
                if (!$gProvider->fileExists($user, $row->gdrive_file_id)) {
                     \Log::warning('downloadById: GDrive file missing', ['id' => $row->gdrive_file_id]);
                     return response()->json(['error' => 'file_not_found_gdrive'], 404);
                }

                $stream = $gProvider->getFileStream($user, $row->gdrive_file_id);
                $meta = $gProvider->getFileMeta($user, $row->gdrive_file_id);
                $size = $meta ? $meta->size : 0;
                if (!$stream || $size <= 0) {
                    return response()->json(['error' => 'stream_open_failed'], 500);
                }

                $tmpCloudPath = $this->writeStreamToTempZip($stream, 'nps_gd_bid_');
                if (is_resource($stream)) {
                    fclose($stream);
                }
                if (!$tmpCloudPath) {
                    return response()->json(['error' => 'stream_open_failed'], 500);
                }
                $cleanupPaths[] = $tmpCloudPath;
                $fullPath = $tmpCloudPath;
            }

            if ($fullPath === null || !is_file($fullPath) || !is_readable($fullPath)) {
                return response()->json(['error' => 'stream_open_failed'], 500);
            }

            $prepared = $this->ensureZipHasSaveMeta($fullPath, $row, $src === 'local_saves' || $src === 'local_default');
            if (!$prepared) {
                return response()->json(['error' => 'invalid_backup_structure'], 500);
            }
            if (!empty($prepared['cleanup_path'])) {
                $cleanupPaths[] = $prepared['cleanup_path'];
            }
            $fullPath = $prepared['path'];
            $stream = fopen($fullPath, 'rb');
            $size = filesize($fullPath) ?: 0;
            if (!$stream || $size <= 0) {
                return response()->json(['error' => 'stream_open_failed'], 500);
            }

            $head = fread($stream, 4);
            $zipSigs = ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"];
            if ($head === false || strlen($head) !== 4 || !in_array($head, $zipSigs, true)) {
                if (is_resource($stream)) fclose($stream);
                foreach ($cleanupPaths as $cleanupPath) {
                    @unlink($cleanupPath);
                }
                return response()->json(['error' => 'invalid_zip_source'], 500);
            }

            return response()->streamDownload(
                function () use ($stream, $head, $cleanupPaths) {
                    try {
                        echo $head;
                        fpassthru($stream);
                    } finally {
                        if (is_resource($stream)) fclose($stream);
                        foreach ($cleanupPaths as $cleanupPath) {
                            @unlink($cleanupPath);
                        }
                    }
                },
                'backup.zip',
                [
                    'Content-Type' => 'application/zip',
                    'Content-Length' => (string)$size,
                    'Content-Encoding' => 'identity',
                    'Accept-Ranges' => 'none',
                    'X-NPShop-Backup-Id' => (string)$row->id,
                    'X-NPShop-Source' => $src,
                ]
            );

        } catch (\Throwable $e) {
            \Log::error('downloadById failed', [
                'id' => $id, 
                'src' => $src,
                'msg' => $e->getMessage()
            ]);
            foreach ($cleanupPaths as $cleanupPath) {
                @unlink($cleanupPath);
            }
            return response()->json(['error' => 'internal_error'], 500);
        }
    }

    public function download(Request $req)
    {
        $id = (string)$req->query('id', '');
        if ($id === '') {
            abort(400, 'missing_id');
        }

        return app(SaveController::class)->download($req, $id);
    }

    private function ensureZipHasSaveMeta(string $zipPath, Save $row, bool $copyBeforeWrite): ?array
    {
        $targetPath = $zipPath;
        $cleanupPath = null;

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return null;
        }

        $hasMeta = false;
        $metaIndex = $zip->locateName('.save_meta', ZipArchive::FL_NOCASE);
        if ($metaIndex !== false) {
            $hasMeta = true;
        } else {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string)($zip->getNameIndex($i) ?? '');
                if ($entry !== '' && strcasecmp(basename($entry), '.save_meta') === 0) {
                    $hasMeta = true;
                    break;
                }
            }
        }
        $zip->close();

        if ($hasMeta) {
            return ['path' => $targetPath, 'cleanup_path' => null];
        }

        if ($copyBeforeWrite) {
            $copyPath = $this->newTempZipPath('nps_meta_copy_');
            if (!@copy($zipPath, $copyPath)) {
                @unlink($copyPath);
                return null;
            }
            $targetPath = $copyPath;
            $cleanupPath = $copyPath;
        }

        $zip = new ZipArchive();
        if ($zip->open($targetPath) !== true) {
            if ($cleanupPath) {
                @unlink($cleanupPath);
            }
            return null;
        }

        $ok = $zip->addFromString('.save_meta', $this->buildSaveMetaBytes($row));
        $zip->close();
        if (!$ok) {
            if ($cleanupPath) {
                @unlink($cleanupPath);
            }
            return null;
        }

        return ['path' => $targetPath, 'cleanup_path' => $cleanupPath];
    }

    private function writeStreamToTempZip($stream, string $prefix): ?string
    {
        if (!is_resource($stream)) {
            return null;
        }

        $tmpPath = $this->newTempZipPath($prefix);
        $out = fopen($tmpPath, 'wb');
        if (!$out) {
            @unlink($tmpPath);
            return null;
        }

        try {
            while (!feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                if ($chunk === false) {
                    @unlink($tmpPath);
                    return null;
                }
                if ($chunk === '') {
                    continue;
                }
                fwrite($out, $chunk);
            }
        } finally {
            fclose($out);
        }

        return is_file($tmpPath) && filesize($tmpPath) > 0 ? $tmpPath : null;
    }

    private function newTempZipPath(string $prefix): string
    {
        $tmp = tempnam(sys_get_temp_dir(), $prefix);
        if ($tmp === false) {
            throw new \RuntimeException('failed_to_create_temp_file');
        }
        @unlink($tmp);
        return $tmp . '.zip';
    }

    private function buildSaveMetaBytes(Save $row): string
    {
        $titleHex = strtoupper(preg_replace('/[^A-F0-9]/', '', (string)$row->title_id));
        $titleHex = str_pad(substr($titleHex, -16), 16, '0', STR_PAD_LEFT);

        $uidHex = strtoupper(preg_replace('/[^A-F0-9]/', '', (string)$row->slot_name));
        if (strlen($uidHex) !== 32) {
            $uidHex = str_repeat('0', 32);
        }
        $uidHighHex = substr($uidHex, 0, 16);
        $uidLowHex = substr($uidHex, 16, 16);

        $tsSource = $row->save_timestamp ?? $row->updated_at ?? $row->created_at ?? now();
        $unixTs = (int)Carbon::parse($tsSource)->timestamp;
        if ($unixTs <= 0) {
            $unixTs = time();
        }
        $timestampNs = $unixTs * 1000000000;

        $saveDataSize = (int)($row->save_data_size ?? 0);
        if ($saveDataSize <= 0) {
            $saveDataSize = (int)($row->size_bytes ?? 0);
        }

        return
            pack('V', 0x53415645) . // SAVE
            pack('V', max(1, (int)($row->save_revision ?? 1))) .
            $this->hex64ToLittleEndian($titleHex) .
            $this->hex64ToLittleEndian($uidLowHex) .
            $this->hex64ToLittleEndian($uidHighHex) .
            $this->uint64ToLittleEndian($saveDataSize) .
            $this->uint64ToLittleEndian((int)($row->journal_size ?? 0)) .
            pack('C', max(0, min(255, (int)($row->save_data_type ?? 0)))) .
            pack('C', max(0, min(255, (int)($row->save_data_rank ?? 0)))) .
            pack('v', max(0, min(65535, (int)($row->save_data_index ?? 0)))) .
            $this->uint64ToLittleEndian((int)($row->owner_id ?? 0)) .
            $this->uint64ToLittleEndian($timestampNs) .
            pack('V', max(0, (int)($row->save_space_id ?? 0))) .
            str_repeat("\0", 16);
    }

    private function uint64ToLittleEndian(int $value): string
    {
        if ($value < 0) {
            $value = 0;
        }

        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= chr($value % 256);
            $value = intdiv($value, 256);
        }
        return $out;
    }

    private function hex64ToLittleEndian(string $hex): string
    {
        $hex = strtoupper(preg_replace('/[^A-F0-9]/', '', $hex));
        $hex = str_pad(substr($hex, -16), 16, '0', STR_PAD_LEFT);
        $bin = hex2bin($hex);
        if ($bin === false) {
            return str_repeat("\0", 8);
        }
        return strrev($bin);
    }

    private function parseTimestamp($rawTs)
    {
        $rawTs = (int)$rawTs;
        if ($rawTs > 1000000000000) {
            $rawTs = (int)floor($rawTs / 1_000_000_000);
        }
        if ($rawTs <= 0 || $rawTs > time() + 86400) {
            $rawTs = time();
        }
        return Carbon::createFromTimestamp($rawTs);
    }

    private function inferTitleIdFromZipBytes(string $bytes): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nps_tid_');
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive();
        $tid = null;
        if ($zip->open($tmp) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (preg_match('/([0-9A-F]{16})/i', $name, $m)) {
                    $tid = strtoupper($m[1]);
                    break;
                }
            }
            $zip->close();
        }
        @unlink($tmp);
        return $tid;
    }

    private function zipEnumerateEntries(string $bytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nps_enum_');
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive();
        $files = [];
        if ($zip->open($tmp) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $files[] = $zip->getNameIndex($i);
            }
            $zip->close();
        }
        @unlink($tmp);
        return $files;
    }

    private function inferProfilesFromZipIndex(array $files, ?string $titleId): array
    {
        $profiles = [];
        foreach ($files as $f) {
            $f = str_replace('\\', '/', $f);
            // Procura por algo como JKSV/Game [TID]/Profile/
            if (preg_match('#/([^/]+)/$#', $f, $m)) {
                $profiles[] = $m[1];
            }
        }
        return array_unique($profiles);
    }

    private function detectToolsFromZipIndex(array $files): array
    {
        $tools = [];
        foreach ($files as $f) {
            $f = str_replace('\\', '/', $f);
            if (stripos($f, 'JKSV/') !== false) $tools['jksv'] = true;
            if (stripos($f, 'Checkpoint/') !== false) $tools['checkpoint'] = true;
            if (stripos($f, 'EdiZon/') !== false) $tools['edizon'] = true;
            if (strcasecmp(basename($f), 'save.dat') === 0) $tools['raw'] = true;
        }
        return $tools;
    }

    private function mergeParsedStatsWithClassification(array $stats, array $classification): array
    {
        $npshop = isset($stats['npshop']) && is_array($stats['npshop']) ? $stats['npshop'] : [];
        $npshop['classification'] = $classification;
        $stats['npshop'] = $npshop;

        return $stats;
    }

    private function classifyIncomingSave(
        int $userId,
        string $titleId,
        string $slotName,
        string $sha256,
        int $sizeBytes,
        mixed $progressPercent,
        ?string $provider,
        ?string $format,
        array $stats
    ): array {
        $existing = Save::query()
            ->where('user_id', $userId)
            ->where('title_id', strtoupper($titleId))
            ->where('slot_name', $slotName)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get([
                'id',
                'sha256',
                'size_bytes',
                'progress_percent',
                'storage_provider',
                'parsed_format',
                'parsed_stats',
                'updated_at',
                'created_at',
                'gdrive_file_id',
            ]);

        $incoming = (object) [
            'id' => null,
            'sha256' => $sha256,
            'size_bytes' => $sizeBytes,
            'progress_percent' => is_numeric($progressPercent) ? (float) $progressPercent : null,
            'storage_provider' => $provider,
            'parsed_format' => $format,
            'parsed_stats' => $stats,
            'updated_at' => now(),
            'created_at' => now(),
            'gdrive_file_id' => !empty($provider) ? 'pending-cloud' : null,
        ];

        return $this->deriveClassificationForCandidate($incoming, $existing);
    }

    private function deriveClassificationForCandidate(object $candidate, $existing): array
    {
        $candidateHash = strtolower(trim((string) ($candidate->sha256 ?? '')));
        $candidateProgress = is_numeric($candidate->progress_percent ?? null) ? (float) $candidate->progress_percent : null;
        $candidateProvider = strtolower(trim((string) ($candidate->storage_provider ?? '')));
        $candidateFormat = strtolower(trim((string) ($candidate->parsed_format ?? 'unknown')));
        $candidateStats = is_array($candidate->parsed_stats ?? null) ? $candidate->parsed_stats : [];

        foreach ($existing as $row) {
            $rowHash = strtolower(trim((string) ($row->sha256 ?? '')));
            if ($candidateHash !== '' && $rowHash !== '' && $candidateHash === $rowHash) {
                return [
                    'key' => 'backup',
                    'label' => 'Backup',
                    'reason' => 'Hash idêntico a um save anterior do mesmo slot.',
                    'confidence' => 'high',
                ];
            }
        }

        $rows = collect([$candidate])->merge($existing);
        $best = $rows->sortByDesc(fn ($row) => $this->scoreSaveReliability($row))->first();
        $latestExisting = $existing->first();
        $bestProgress = is_numeric($best->progress_percent ?? null) ? (float) $best->progress_percent : null;

        $trusted = $this->isTrustedSaveCandidate($candidateProvider, $candidateFormat, $candidateStats, $candidateProgress);

        if ($latestExisting === null) {
            return [
                'key' => 'primary',
                'label' => 'Principal',
                'reason' => 'Primeiro save registrado para este slot.',
                'confidence' => 'high',
            ];
        }

        if (($best->id ?? null) === null && $trusted) {
            return [
                'key' => 'latest_trusted',
                'label' => 'Mais recente confiavel',
                'reason' => 'Upload mais novo com parser ou nuvem e sem sinais de regressão forte.',
                'confidence' => 'medium',
            ];
        }

        if (($best->id ?? null) === null) {
            return [
                'key' => 'primary',
                'label' => 'Principal',
                'reason' => 'Melhor candidato atual do slot por progresso, parser e integridade.',
                'confidence' => 'medium',
            ];
        }

        if ($bestProgress !== null && $candidateProgress !== null && $candidateProgress < ($bestProgress - 8)) {
            return [
                'key' => 'experimental',
                'label' => 'Experimental',
                'reason' => 'O save novo ficou bem abaixo do melhor progresso já registrado neste slot.',
                'confidence' => 'medium',
            ];
        }

        if (!$trusted) {
            return [
                'key' => 'backup',
                'label' => 'Backup',
                'reason' => 'Mantido como cópia secundária porque ainda não tem confiança suficiente.',
                'confidence' => 'medium',
            ];
        }

        return [
            'key' => 'latest_trusted',
            'label' => 'Mais recente confiavel',
            'reason' => 'Upload recente com sinais consistentes de confiabilidade.',
            'confidence' => 'medium',
        ];
    }

    private function scoreSaveReliability(object $row): float
    {
        $progress = is_numeric($row->progress_percent ?? null) ? (float) $row->progress_percent : 0.0;
        $provider = strtolower(trim((string) ($row->storage_provider ?? '')));
        $format = strtolower(trim((string) ($row->parsed_format ?? 'unknown')));
        $stats = is_array($row->parsed_stats ?? null) ? $row->parsed_stats : [];
        $score = $progress * 2.5;

        if (!empty($row->gdrive_file_id) || in_array($provider, ['google', 'onedrive'], true)) {
            $score += 20;
        }

        if (!in_array($format, ['', 'unknown', 'raw'], true)) {
            $score += 12;
        }

        $edizon = isset($stats['edizon']) && is_array($stats['edizon']) ? $stats['edizon'] : [];
        if (!empty($edizon['match'])) {
            $score += 18;
        }

        if (!empty($stats)) {
            $score += 5;
        }

        $updatedAt = $row->updated_at ?? $row->created_at ?? null;
        if ($updatedAt) {
            $score += max(0, 10 - min(10, now()->diffInDays(Carbon::parse($updatedAt))));
        }

        return $score;
    }

    private function isTrustedSaveCandidate(string $provider, string $format, array $stats, ?float $progressPercent): bool
    {
        if (in_array($provider, ['google', 'onedrive'], true)) {
            return true;
        }

        if (!in_array($format, ['', 'unknown', 'raw'], true)) {
            return true;
        }

        $edizon = isset($stats['edizon']) && is_array($stats['edizon']) ? $stats['edizon'] : [];
        if (!empty($edizon['match'])) {
            return true;
        }

        return $progressPercent !== null;
    }

    private function persistGameImageFromSaveIcon(string $programId, string $iconData): void
    {
        if ($this->isBlockedGameImageBytes($iconData) || !$this->looksLikeValidImageBytes($iconData)) {
            return;
        }

        $disk = Storage::disk('public');
        $relativePath = 'site/images/' . strtoupper(trim($programId)) . '.jpg';

        // Não sobrescreve um cache local já válido.
        if ($this->isValidExistingGameImage($disk, $relativePath)) {
            return;
        }

        $disk->put($relativePath, $iconData);
    }

    private function isValidExistingGameImage($disk, string $relativePath): bool
    {
        if (!$disk->exists($relativePath)) {
            return false;
        }

        try {
            $raw = (string) $disk->get($relativePath);
            if ($this->isBlockedGameImageBytes($raw)) {
                return false;
            }
            return $this->looksLikeValidImageBytes($raw);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function looksLikeValidImageBytes(string $bytes): bool
    {
        if ($bytes === '' || strlen($bytes) < 512) {
            return false;
        }

        if (function_exists('getimagesizefromstring')) {
            return @getimagesizefromstring($bytes) !== false;
        }

        return true;
    }

    private function isBlockedGameImageBytes(string $bytes): bool
    {
        if ($bytes === '') {
            return true;
        }

        return in_array(hash('sha256', $bytes), self::BLOCKED_GAME_IMAGE_HASHES, true);
    }
}
