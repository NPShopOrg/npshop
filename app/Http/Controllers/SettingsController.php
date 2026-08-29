<?php

namespace App\Http\Controllers;

use App\Mail\AccountDeletionTokenMail;
use App\Models\AccountDeletionToken;
use App\Models\User;
use App\Models\Game;
use App\Models\GameShare;
use App\Models\GameUpdate;
use App\Models\GameDlc;
use App\Models\Save;
use App\Models\UserSaveSanitizeOverride;
use App\Models\SaveVerificationItem;
use App\Services\SaveRetentionSanitizerService;
use App\Services\Storage\GoogleDriveProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use ZipArchive;

class SettingsController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $gameImportEnabled = false;

        // Check connection status based on token existence
        $googleConnected = !empty($user->google_token);
        $oneDriveConnected = !empty($user->onedrive_token);

        $saveProvider = $user->save_storage_provider ?? 'google';
        $saveSanitizeMode = strtolower((string) ($user->save_sanitize_mode ?? 'keep_all'));
        if (!in_array($saveSanitizeMode, ['keep_all', 'keep_last', 'keep_last_n'], true)) {
            $saveSanitizeMode = 'keep_all';
        }
        $saveSanitizeKeepN = max(1, min((int) ($user->save_sanitize_keep_n ?? 3), 100));
        $saveSanitizeOverrides = UserSaveSanitizeOverride::query()
            ->where('user_id', $user->id)
            ->orderBy('title_id')
            ->get(['title_id', 'mode', 'keep_n']);
        $saveSanitizeGames = $this->buildSaveSanitizeGameOptions($user);
        $canUseReferralProgram = $user->canUseReferralProgram();
        $isPremiumDonor = $user->hasReachedAnnualSupport();
        $premiumSupportSnapshot = $user->annualSupportStatusSnapshot();
        $showPremiumLibraryOnConsole = $user->show_premium_library_on_console;
        if ($showPremiumLibraryOnConsole === null) {
            $showPremiumLibraryOnConsole = $isPremiumDonor;
        }
        $tinfoilUsers = $isPremiumDonor
            ? $user->tinfoilUsers()->orderByDesc('id')->get()
            : collect();
        $referralCode = $canUseReferralProgram ? strtoupper((string) ($user->referral_code ?? '')) : '';
        $referralLink = $canUseReferralProgram && $referralCode !== '' ? route('register', ['ref' => $referralCode]) : null;
        $referralSalesCount = $canUseReferralProgram
            ? \App\Models\Donation::query()
                ->where('referral_user_id', $user->id)
                ->where('status', 'approved')
                ->whereNotNull('paid_at')
                ->count()
            : 0;
        $referralCommissionBalance = $canUseReferralProgram ? (float) ($user->referral_commission_balance ?? 0) : 0.0;

        $twoFactorEnabled = (bool)($user->two_factor_enabled ?? false);
        $twoFactorPendingSecret = (string)session('settings_2fa_secret', '');
        $twoFactorQrSvg = null;

        if ($twoFactorPendingSecret !== '') {
            try {
                $twoFactorQrSvg = QrCode::size(180)
                    ->margin(1)
                    ->generate($this->buildOtpAuthUri($user, $twoFactorPendingSecret));
            } catch (\Throwable) {
                $twoFactorQrSvg = null;
            }
        }

        return view('settings.index', compact(
            'user',
            'gameImportEnabled',
            'googleConnected',
            'oneDriveConnected',
            'saveProvider',
            'saveSanitizeMode',
            'saveSanitizeKeepN',
            'saveSanitizeOverrides',
            'saveSanitizeGames',
            'canUseReferralProgram',
            'isPremiumDonor',
            'premiumSupportSnapshot',
            'showPremiumLibraryOnConsole',
            'tinfoilUsers',
            'referralCode',
            'referralLink',
            'referralSalesCount',
            'referralCommissionBalance',
            'twoFactorEnabled',
            'twoFactorPendingSecret',
            'twoFactorQrSvg'
        ));
    }

    public function update(Request $request)
    {
        $user = Auth::user();
        
        $canUseReferralProgram = $user->canUseReferralProgram();
        $rules = [
            'save_storage_provider' => 'required|in:google,onedrive',
            'save_sanitize_mode' => 'required|in:keep_all,keep_last,keep_last_n',
            'save_sanitize_keep_n' => 'nullable|integer|min:1|max:100',
            'sanitize_overrides' => 'nullable|array|max:200',
            'sanitize_overrides.*.title_id' => ['nullable', 'string', 'max:32', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'sanitize_overrides.*.mode' => 'nullable|in:keep_all,keep_last,keep_last_n',
            'sanitize_overrides.*.keep_n' => 'nullable|integer|min:1|max:100',
            'notify_email_system' => 'nullable|boolean',
            'notify_email_news' => 'nullable|boolean',
            'notify_push_enabled' => 'nullable|boolean',
            'notify_push_system' => 'nullable|boolean',
            'notify_push_news' => 'nullable|boolean',
            'show_premium_library_on_console' => 'nullable|boolean',
        ];

        if ($canUseReferralProgram) {
            $rules['referral_code'] = 'nullable|string|min:4|max:32|regex:/^[A-Za-z0-9]+$/|unique:users,referral_code,' . $user->id;
            $rules['creator_channel_name'] = 'nullable|string|max:120';
            $rules['creator_channel_url'] = 'nullable|url|max:255';
            $rules['creator_contact_email'] = 'nullable|email|max:180';
            $rules['creator_media_kit_url'] = 'nullable|url|max:255';
            $rules['creator_bio'] = 'nullable|string|max:1200';
        }

        $request->validate($rules);

        $user->save_storage_provider = $request->input('save_storage_provider');
        $user->save_sanitize_mode = $request->input('save_sanitize_mode', 'keep_all');
        $user->save_sanitize_keep_n = $request->filled('save_sanitize_keep_n')
            ? max(1, min((int) $request->input('save_sanitize_keep_n'), 100))
            : null;
        if ($canUseReferralProgram) {
            $requestedReferralCode = strtoupper(trim((string) $request->input('referral_code', '')));
            if ($requestedReferralCode !== '') {
                $user->referral_code = $requestedReferralCode;
            }

            $user->creator_channel_name = trim((string) $request->input('creator_channel_name', '')) ?: null;
            $user->creator_channel_url = trim((string) $request->input('creator_channel_url', '')) ?: null;
            $user->creator_contact_email = trim((string) $request->input('creator_contact_email', '')) ?: null;
            $user->creator_media_kit_url = trim((string) $request->input('creator_media_kit_url', '')) ?: null;
            $user->creator_bio = trim((string) $request->input('creator_bio', '')) ?: null;
        } else {
            $user->referral_code = null;
            $user->creator_channel_name = null;
            $user->creator_channel_url = null;
            $user->creator_contact_email = null;
            $user->creator_media_kit_url = null;
            $user->creator_bio = null;
        }
        $user->notify_email_system = $request->boolean('notify_email_system');
        $user->notify_email_news = $request->boolean('notify_email_news');
        $user->notify_push_enabled = $request->boolean('notify_push_enabled');
        $user->notify_push_system = $request->boolean('notify_push_system');
        $user->notify_push_news = $request->boolean('notify_push_news');
        // Only persist the preference when the user has active premium access.
        // For non-premium users, null preserves the dynamic default (auto-enable when premium is granted).
        if ($user->hasReachedAnnualSupport()) {
            $user->show_premium_library_on_console = $request->boolean('show_premium_library_on_console');
        } else {
            $user->show_premium_library_on_console = null;
        }
        $user->save();

        $overridePayload = collect($request->input('sanitize_overrides', []))
            ->map(function ($row) {
                if (!is_array($row)) {
                    return null;
                }

                $titleId = strtoupper(trim((string) ($row['title_id'] ?? '')));
                $mode = strtolower(trim((string) ($row['mode'] ?? '')));
                $keepN = isset($row['keep_n']) && $row['keep_n'] !== ''
                    ? max(1, min((int) $row['keep_n'], 100))
                    : null;

                if (!preg_match('/^[0-9A-F]{16}$/', $titleId)) {
                    return null;
                }
                if (!in_array($mode, ['keep_all', 'keep_last', 'keep_last_n'], true)) {
                    return null;
                }

                return [
                    'title_id' => $titleId,
                    'mode' => $mode,
                    'keep_n' => $keepN,
                ];
            })
            ->filter()
            ->unique('title_id')
            ->values();

        $incomingTitleIds = $overridePayload->pluck('title_id')->all();

        UserSaveSanitizeOverride::query()
            ->where('user_id', $user->id)
            ->when(!empty($incomingTitleIds), function ($query) use ($incomingTitleIds) {
                $query->whereNotIn('title_id', $incomingTitleIds);
            }, function ($query) {
                // sem overrides válidos recebidos, remove todos
                $query->whereRaw('1=1');
            })
            ->delete();

        foreach ($overridePayload as $override) {
            UserSaveSanitizeOverride::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'title_id' => $override['title_id'],
                ],
                [
                    'mode' => $override['mode'],
                    'keep_n' => $override['keep_n'],
                ]
            );
        }

        return redirect()->route('settings.index')->with('success', 'Configurações atualizadas com sucesso.');
    }

    public function runSaveSanitizeNow(Request $request, SaveRetentionSanitizerService $sanitizer)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'title_id' => ['required', 'string', 'regex:/^[A-Fa-f0-9]{16}$/'],
        ]);

        $titleId = strtoupper(trim((string) $validated['title_id']));
        $isOwnedTitle = Save::query()
            ->where('user_id', $user->id)
            ->whereRaw('UPPER(TRIM(title_id)) = ?', [$titleId])
            ->exists();

        if (!$isOwnedTitle) {
            $errorMessage = 'Jogo inválido para sanitização manual.';
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $errorMessage,
                ], 422);
            }

            return redirect()->route('settings.index')->with('error', $errorMessage);
        }

        $result = $sanitizer->sanitizeForUserTitle($user, $titleId);
        $titleName = Game::resolveTitleByTitleId($titleId);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'title_id' => $titleId,
                'title_name' => $titleName,
                'mode' => (string) ($result['mode'] ?? SaveRetentionSanitizerService::MODE_KEEP_ALL),
                'keep' => $result['keep'] ?? null,
                'scanned' => (int) ($result['scanned'] ?? 0),
                'deleted' => (int) ($result['deleted'] ?? 0),
                'skipped' => (int) ($result['skipped'] ?? 0),
                'executed_at' => now()->toIso8601String(),
            ]);
        }

        return redirect()
            ->route('settings.index')
            ->with('success', "Sanitização executada para {$titleName} ({$titleId}).");
    }

    public function wipeGames(Request $request)
    {
        $user = Auth::user();
        
        // Use a transaction to ensure atomicity
        try {
            DB::transaction(function() use ($user) {
                // 1. Get user's game IDs
                $gameIds = Game::where('user_id', $user->id)->pluck('id');

                // 2. Delete related Children (Updates/DLCs)
                if ($gameIds->isNotEmpty()) {
                    $titleIds = Game::whereIn('id', $gameIds)->pluck('titleid');
                    GameUpdate::whereIn('base_title_id', $titleIds)->delete();
                    GameDlc::whereIn('base_title_id', $titleIds)->delete();
                    
                    // Also delete shares related to these games (if any, though shares are usually linked to user too)
                    // GameShare links to game_id. 
                    GameShare::whereIn('game_id', $gameIds)->delete();
                }

                // 3. Delete Games themselves
                Game::where('user_id', $user->id)->delete();

                // 4. Delete Shares owed by user (double check to catch any loose ones, though the above handles shares BY game)
                // If the user shared games they DON'T own (access?), that's different.
                // The request says "zerando models Games, Shares".
                // Assuming "Shares" means "Shares created by me".
                GameShare::where('owner_id', $user->id)->delete();
                
                // Note: We DO NOT touch Saves or TinfoilUsers etc.
            });

            return redirect()->route('settings.index')->with('success', 'Biblioteca de jogos limpa com sucesso.');

        } catch (\Exception $e) {
            return redirect()->route('settings.index')->with('error', 'Erro ao limpar biblioteca: ' . $e->getMessage());
        }
    }

    public function wipeSaves(Request $request)
    {
        $user = Auth::user();

        try {
            DB::transaction(function () use ($user) {
                Save::where('user_id', $user->id)->delete();
                SaveVerificationItem::where('user_id', $user->id)->delete();
            });

            return redirect()
                ->route('settings.index')
                ->with('success', 'Registros de saves removidos com sucesso. Nenhum arquivo foi excluído dos provedores.');
        } catch (\Exception $e) {
            return redirect()
                ->route('settings.index')
                ->with('error', 'Erro ao limpar registros de saves: ' . $e->getMessage());
        }
    }

    public function downloadAllSaves(Request $request)
    {
        $user = Auth::user();
        $rows = Save::where('user_id', $user->id)
            ->orderBy('created_at')
            ->get();

        if ($rows->isEmpty()) {
            return redirect()->route('settings.index')->with('error', 'Nenhum save encontrado para download.');
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'npshop-saves-');
        if ($zipPath === false) {
            return redirect()->route('settings.index')->with('error', 'Não foi possível preparar o arquivo de download.');
        }

        @unlink($zipPath);
        $zipPath .= '.zip';

        $tmpParts = [];

        try {
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return redirect()->route('settings.index')->with('error', 'Falha ao criar pacote de saves.');
            }

            $manifest = [
                'generated_at' => now()->toIso8601String(),
                'user_id' => $user->id,
                'total_candidates' => $rows->count(),
                'added' => [],
                'missing' => [],
            ];

            foreach ($rows as $save) {
                $entry = $this->buildSaveEntryName($save);

                if ($local = $this->resolveLocalSavePath($save->path)) {
                    $zip->addFile($local, $entry);
                    $manifest['added'][] = [
                        'save_id' => $save->id,
                        'entry' => $entry,
                        'source' => 'local',
                    ];
                    continue;
                }

                $cloud = $this->resolveCloudStream($save, $user);
                if ($cloud) {
                    $tmp = tempnam(sys_get_temp_dir(), 'npshop-save-part-');
                    if ($tmp !== false) {
                        $out = fopen($tmp, 'wb');
                        if ($out !== false) {
                            $written = $this->copyStreamToFile($cloud['stream'], $out, 18);
                            fclose($out);
                            if (is_resource($cloud['stream'])) {
                                fclose($cloud['stream']);
                            }

                            if ($written > 0 && filesize($tmp) > 0) {
                                $zip->addFile($tmp, $entry);
                                $tmpParts[] = $tmp;
                                $manifest['added'][] = [
                                    'save_id' => $save->id,
                                    'entry' => $entry,
                                    'source' => $cloud['source'],
                                ];
                                continue;
                            }
                        }
                    }
                }

                $manifest['missing'][] = [
                    'save_id' => $save->id,
                    'path' => $save->path,
                    'gdrive_file_id' => $save->gdrive_file_id,
                    'storage_provider' => $save->storage_provider,
                ];
            }

            $zip->addFromString(
                'manifest.json',
                json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
            $zip->close();

            foreach ($tmpParts as $tmpPart) {
                @unlink($tmpPart);
            }

            if (count($manifest['added']) === 0) {
                @unlink($zipPath);
                return redirect()->route('settings.index')->with('error', 'Nenhum save disponível para exportação no momento.');
            }

            $filename = 'npshop-saves-user-' . $user->id . '-' . now()->format('Ymd_His') . '.zip';
            return response()->download($zipPath, $filename)->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            foreach ($tmpParts as $tmpPart) {
                @unlink($tmpPart);
            }
            @unlink($zipPath);

            Log::error('Erro ao gerar ZIP de saves', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('settings.index')->with('error', 'Falha ao preparar o download dos saves.');
        }
    }

    public function setupAuthenticator(Request $request)
    {
        $user = Auth::user();
        if ((bool)($user->two_factor_enabled ?? false)) {
            return redirect()->route('settings.index')->with('error', '2FA já está ativado para sua conta.');
        }

        session(['settings_2fa_secret' => $this->generateTotpSecret()]);

        return redirect()
            ->route('settings.index')
            ->with('success', 'Escaneie o QR Code e confirme com o código do app autenticador.');
    }

    public function enableAuthenticator(Request $request)
    {
        $user = Auth::user();
        $data = $request->validate([
            'two_factor_code' => 'required|string|max:16',
        ]);

        $secret = (string)session('settings_2fa_secret', '');
        if ($secret === '') {
            return redirect()->route('settings.index')->with('error', 'Sessão de configuração 2FA expirada. Gere um novo QR Code.');
        }

        $code = preg_replace('/\D/', '', (string)$data['two_factor_code']);
        if (!$this->verifyTotp($secret, $code)) {
            return redirect()->route('settings.index')->with('error', 'Código 2FA inválido. Verifique o app autenticador.');
        }

        $user->two_factor_secret = Crypt::encryptString($secret);
        $user->two_factor_enabled = true;
        $user->save();

        session()->forget('settings_2fa_secret');

        return redirect()->route('settings.index')->with('success', '2FA ativado com sucesso.');
    }

    public function disableAuthenticator(Request $request)
    {
        $user = Auth::user();
        if (!(bool)($user->two_factor_enabled ?? false) || empty($user->two_factor_secret)) {
            return redirect()->route('settings.index')->with('error', '2FA não está ativo.');
        }

        $data = $request->validate([
            'two_factor_disable_code' => 'required|string|max:16',
        ]);

        try {
            $secret = Crypt::decryptString((string)$user->two_factor_secret);
        } catch (\Throwable) {
            return redirect()->route('settings.index')->with('error', 'Não foi possível validar o segredo 2FA.');
        }

        $code = preg_replace('/\D/', '', (string)$data['two_factor_disable_code']);
        if (!$this->verifyTotp($secret, $code)) {
            return redirect()->route('settings.index')->with('error', 'Código 2FA inválido.');
        }

        $user->two_factor_enabled = false;
        $user->two_factor_secret = null;
        $user->save();

        return redirect()->route('settings.index')->with('success', '2FA desativado com sucesso.');
    }

    private function buildSaveEntryName(Save $save): string
    {
        $title = strtoupper(trim((string)($save->title_id ?: 'UNKNOWN')));
        $slot = trim((string)($save->slot_name ?: 'default'));
        $slot = Str::limit(preg_replace('/[^A-Za-z0-9._-]+/', '_', $slot), 80, '');
        $id = (string)$save->id;

        return "{$title}/{$slot}/{$id}.zip";
    }

    private function resolveLocalSavePath(?string $rawPath): ?string
    {
        $path = trim((string)$rawPath);
        if ($path === '') {
            return null;
        }

        $path = ltrim(str_replace('\\', '/', $path), '/');
        $variants = array_values(array_unique(array_filter([
            $path,
            str_starts_with($path, 'saves/') ? substr($path, 6) : null,
            str_starts_with($path, 'app/') ? substr($path, 4) : null,
            str_starts_with($path, 'public/') ? substr($path, 7) : null,
        ])));

        foreach ($variants as $variant) {
            $full = storage_path('saves/' . $variant);
            if (is_file($full)) {
                return $full;
            }
        }

        $candidateDisks = array_values(array_unique(array_filter([
            'saves',
            config('filesystems.default', 'local'),
            'local',
        ])));

        foreach ($candidateDisks as $diskName) {
            foreach ($variants as $variant) {
                if (Storage::disk($diskName)->exists($variant)) {
                    return Storage::disk($diskName)->path($variant);
                }
            }
        }

        return null;
    }

    private function resolveCloudStream(Save $save, User $user): ?array
    {
        $fileId = trim((string)$save->gdrive_file_id);
        if ($fileId === '') {
            return null;
        }

        $preferred = strtolower((string)($save->storage_provider ?: $user->save_storage_provider ?: 'google'));
        $providers = $preferred === 'onedrive' ? ['onedrive', 'google'] : ['google', 'onedrive'];

        foreach ($providers as $provider) {
            try {
                if ($provider === 'onedrive') {
                    $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
                    $stream = $onedriveCtl->getOnedriveFileStream($user->id, $fileId);
                    if (!$stream) {
                        continue;
                    }

                    return [
                        'stream' => $stream,
                        'source' => 'onedrive',
                    ];
                }

                /** @var GoogleDriveProvider $gProvider */
                $gProvider = app(GoogleDriveProvider::class);
                $stream = $gProvider->getFileStream($user, $fileId);
                if (!$stream) {
                    continue;
                }

                return [
                    'stream' => $stream,
                    'source' => 'google',
                ];
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function copyStreamToFile($input, $output, int $maxSeconds = 18): int
    {
        if (!is_resource($input) || !is_resource($output)) {
            return 0;
        }

        @stream_set_timeout($input, 8);

        $startedAt = microtime(true);
        $written = 0;
        $chunkSize = 262144;

        while (!feof($input)) {
            if ((microtime(true) - $startedAt) > $maxSeconds) {
                return 0;
            }

            $chunk = fread($input, $chunkSize);
            if ($chunk === false) {
                return 0;
            }

            if ($chunk === '') {
                $meta = stream_get_meta_data($input);
                if (!empty($meta['timed_out'])) {
                    return 0;
                }
                usleep(100000);
                continue;
            }

            $bytes = fwrite($output, $chunk);
            if ($bytes === false) {
                return 0;
            }

            $written += $bytes;
        }

        return $written;
    }

    private function buildOtpAuthUri(User $user, string $secret): string
    {
        $issuer = (string)config('app.name', 'NPShop');
        $label = rawurlencode($issuer . ':' . $user->email);
        $issuerEncoded = rawurlencode($issuer);

        return "otpauth://totp/{$label}?secret={$secret}&issuer={$issuerEncoded}&algorithm=SHA1&digits=6&period=30";
    }

    private function generateTotpSecret(int $length = 32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $max = strlen($alphabet) - 1;
        $secret = '';

        for ($i = 0; $i < $length; $i++) {
            $secret .= $alphabet[random_int(0, $max)];
        }

        return $secret;
    }

    private function verifyTotp(string $secret, string $code, int $window = 1): bool
    {
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $timeSlice = (int) floor(time() / 30);
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals($this->totpCode($secret, $timeSlice + $i), $code)) {
                return true;
            }
        }

        return false;
    }

    private function totpCode(string $secret, int $timeSlice): string
    {
        $key = $this->base32Decode($secret);
        if ($key === '') {
            return '000000';
        }

        $time = pack('N*', 0) . pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $time, $key, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $binary = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        return str_pad((string)($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $value): string
    {
        $value = strtoupper(preg_replace('/[^A-Z2-7]/', '', $value));
        if ($value === '') {
            return '';
        }

        $map = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'));
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        foreach (str_split($value) as $char) {
            if (!isset($map[$char])) {
                continue;
            }

            $buffer = ($buffer << 5) | $map[$char];
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }

    private function buildSaveSanitizeGameOptions(User $user)
    {
        $saveRows = Save::query()
            ->where('user_id', $user->id)
            ->whereNotNull('title_id')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get(['title_id', 'game_name']);

        $options = collect();
        foreach ($saveRows as $row) {
            $titleId = $this->normalizeSwitchTitleId($row->title_id);
            if ($titleId === null || $options->has($titleId)) {
                continue;
            }

            $label = trim((string) ($row->game_name ?? ''));
            if ($label === '') {
                $label = Game::resolveTitleByTitleId($titleId, $titleId);
            }

            $options->put($titleId, $label);
        }

        $gameRows = Game::query()
            ->where('user_id', $user->id)
            ->whereNotNull('titleid')
            ->whereNotNull('title')
            ->whereRaw("TRIM(title) <> ''")
            ->get(['titleid', 'title']);

        foreach ($gameRows as $row) {
            $titleId = $this->normalizeSwitchTitleId($row->titleid);
            if ($titleId === null || $options->has($titleId)) {
                continue;
            }

            $options->put($titleId, trim((string) $row->title));
        }

        return $options
            ->map(fn ($label, $titleId) => [
                'title_id' => $titleId,
                'label' => trim((string) $label) !== '' ? trim((string) $label) : $titleId,
            ])
            ->sortBy(fn ($row) => strtolower((string) $row['label']))
            ->values();
    }

    private function normalizeSwitchTitleId(?string $raw): ?string
    {
        $titleId = strtoupper(trim((string) $raw));
        if (!preg_match('/^[0-9A-F]{16}$/', $titleId)) {
            return null;
        }

        return $titleId;
    }
}
