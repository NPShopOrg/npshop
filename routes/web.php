<?php

use App\Http\Controllers\BandwidthController;
use App\Http\Controllers\AffiliateRedirectController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscordIntegrationController;
use App\Http\Controllers\DeviceCodeController;
use App\Http\Controllers\DeviceWebController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileWebController;
use App\Http\Controllers\FtpController;
use App\Http\Controllers\HomebrewRepositoryController;
use App\Http\Controllers\HbAppReleasePortalController;
use App\Http\Controllers\CheatController;
use App\Http\Controllers\CreatorDashboardController;
use App\Http\Controllers\Admin\HbAppUpdateAdminController;
use App\Http\Controllers\Admin\B2MultipartUploadController;
use App\Http\Controllers\Admin\ForwarderAdminController;
use App\Http\Controllers\Admin\RetroarchForwarderController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\GameFolderController;
use App\Http\Controllers\GoogleDriveController;
use App\Http\Controllers\JobStatusController;
use App\Http\Controllers\MercadoPaymentController;
use App\Http\Controllers\OneDriveController;
use App\Http\Controllers\MarketplaceOfferController;
use App\Http\Controllers\MarketplaceWatchController;
use App\Http\Controllers\NotificationCenterController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProxyDownloadController;
use App\Http\Controllers\GameRequestController;
use App\Http\Controllers\SaveController;
use App\Http\Controllers\SaveUploadController;
use App\Http\Controllers\SocialAdminController;
use App\Http\Controllers\SocialInboxController;
use App\Http\Controllers\SysmoduleInstallQueueController;
use App\Http\Controllers\TutorialController;
use App\Http\Controllers\TinfoilUserController;
use App\Http\Controllers\TranslationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserSummaryController;
use App\Services\TinfoilDrmService;
use App\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

// Rotas de autenticação (Laravel Breeze/Jetstream/etc.)
require __DIR__ . '/auth.php';
Route::post('/discord/interactions', [DiscordIntegrationController::class, 'interactions'])
    ->name('discord.interactions');

Route::get('/discord/linked-role-verify', [DiscordIntegrationController::class, 'linkedRoleVerify'])
    ->name('discord.linked-role.verify');

// Public 128x128 icon thumbnail for the background-download overlay (the Tesla
// overlay can't decode the full 1024x1024 icon in its tiny heap). Resized with
// GD, cached on disk. No auth — icons aren't sensitive.
Route::get('/icon-thumb/{tid}', [ProxyDownloadController::class, 'iconThumb'])
    ->name('icon.thumb')->where('tid', '[0-9A-Fa-f]{16}');

Route::group(['prefix' => 'download'], function () {

    Route::get('/game/{id}', [ProxyDownloadController::class, 'downloadGame'])
        ->middleware(['tinfoil.auth', 'safe.console'])
        ->withoutMiddleware([
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ])
        ->name('download.game');

    Route::get('/update/{id}', [ProxyDownloadController::class, 'downloadUpdate'])
        ->middleware(['tinfoil.auth', 'safe.console'])
        ->withoutMiddleware([
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ])
        ->name('download.update');

    Route::get('/dlc/{id}', [ProxyDownloadController::class, 'downloadDlc'])
        ->middleware(['tinfoil.auth', 'safe.console'])
        ->withoutMiddleware([
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ])
        ->name('download.dlc');

    // NEW (v2 chunked clients only): returns the chunked install.json URL for a
    // title. Old clients never call these, so the legacy resolve is untouched.
    // Absence/404 here makes the new NRO fall back to the legacy NSP installer.
    $mfMw = [
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
    ];
    Route::get('/game/{id}/install-manifest', [ProxyDownloadController::class, 'gameInstallManifest'])
        ->middleware(['tinfoil.auth', 'safe.console'])->withoutMiddleware($mfMw)
        ->name('download.game.install_manifest');
    Route::get('/update/{id}/install-manifest', [ProxyDownloadController::class, 'updateInstallManifest'])
        ->middleware(['tinfoil.auth', 'safe.console'])->withoutMiddleware($mfMw)
        ->name('download.update.install_manifest');
    Route::get('/dlc/{id}/install-manifest', [ProxyDownloadController::class, 'dlcInstallManifest'])
        ->middleware(['tinfoil.auth', 'safe.console'])->withoutMiddleware($mfMw)
        ->name('download.dlc.install_manifest');
});

// Compatibilidade
Route::get('/download/{id}/{type?}', [ProxyDownloadController::class, 'download'])
    ->middleware(['tinfoil.auth', 'safe.console'])
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
    ])
    ->name('download.proxy');

Route::get('/downloads/{titleid}', [ProxyDownloadController::class, 'downloadByTitleId'])
    ->where('titleid', '[A-Fa-f0-9]{16}')
    ->middleware(['tinfoil.auth', 'safe.console'])
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
    ])
    ->name('download.by_titleid');

// Social Login - Novas Rotas
Route::get('login/{provider}/redirect', [\App\Http\Controllers\Auth\SocialLoginController::class, 'redirectToProvider'])
    ->where('provider', 'google|github|microsoft|twitch|discord')
    ->name('social.redirect');

Route::get('login/{provider}/callback', [\App\Http\Controllers\Auth\SocialLoginController::class, 'handleProviderCallback'])
    ->where('provider', 'google|github|microsoft|twitch|discord')
    ->name('social.callback');

// Social Login - Rotas Antigas
Route::get('auth/{provider}/redirect', [\App\Http\Controllers\Auth\SocialLoginController::class, 'redirectToProvider']);
Route::get('auth/{provider}/callback', [\App\Http\Controllers\Auth\SocialLoginController::class, 'handleProviderCallback']);
Route::get('/auth/discord/start', [\App\Http\Controllers\Auth\SocialLoginController::class, 'startDiscordIntentAuth'])
    ->middleware('auth')
    ->name('auth.discord.start');

/*
|--------------------------------------------------------------------------
| Rotas públicas
|--------------------------------------------------------------------------
*/
Route::middleware(['XSS'])->group(function () {
    Route::get('lang/{locale}', function ($locale) {
        $supported = \App\Http\Middleware\SetLocale::SUPPORTED;
        if (!in_array($locale, $supported, true)) {
            $locale = 'pt';
        }
        session(['locale' => $locale]);
        app()->setLocale($locale);
        if (\Auth::check()) {
            $user = \Auth::user();
            if ($user->lang !== $locale) {
                $user->lang = $locale;
                $user->save();
            }
        }
        return redirect()->back();
    })->name('change.lang');

    Route::get('/out/aff', AffiliateRedirectController::class)
        ->middleware(['throttle:affiliate-out', 'signed:relative'])
        ->name('affiliate.redirect');

    Route::any('/index.tfl', [DashboardController::class, 'tinfoilIndex'])
        ->middleware(['log.tinfoil', 'tinfoil.auth'])
        ->name('tinfoil.index');

    Route::get('/latest.nro', [HomebrewRepositoryController::class, 'latestNro'])->name('homebrew.nro.latest');
    Route::get('/hobbit', function (TinfoilDrmService $tinfoilDrm) {
        // [modelo torrent] Mesma desativacao do /index.tfl.
        if (!config('features.tinfoil_delivery_enabled')) {
            return $tinfoilDrm->responseFromPayload([
                'files' => [],
                'directories' => [],
                'success' => 'O catalogo do NPShop nao e mais servido por Tinfoil. Use o app NPShop no console.',
            ], 'hobbit.tfl');
        }

        $filePath = base_path('wdindex.html');
        if (!is_file($filePath)) {
            return response()->json(['error' => 'wdindex_not_found'], 404);
        }
        $html = file_get_contents($filePath);
        if ($html === false) {
            return response()->json(['error' => 'wdindex_unreadable'], 500);
        }
        $startToken = 'const allGames = ';
        $startPos = strpos($html, $startToken);
        if ($startPos === false) {
            return response()->json(['error' => 'allgames_not_found'], 422);
        }
        $startPos += strlen($startToken);
        $endPos = strpos($html, ";\nconst consoles", $startPos);
        if ($endPos === false) {
            $endPos = strpos($html, ";\r\nconst consoles", $startPos);
        }
        if ($endPos === false) {
            return response()->json(['error' => 'allgames_not_found'], 422);
        }
        $allGamesJson = trim(substr($html, $startPos, $endPos - $startPos));
        $games = json_decode($allGamesJson, true);
        if (!is_array($games)) {
            return response()->json(['error' => 'allgames_invalid_json'], 422);
        }
        $parseSizeToBytes = static function (mixed $rawSize): int {
            $raw = trim((string) $rawSize);
            if ($raw === '') return 0;
            if (preg_match('/^([\d\.,]+)\s*([KMGTP]?B)$/i', $raw, $sizeParts) !== 1) return 0;
            $value = (float) str_replace(',', '.', $sizeParts[1]);
            $unit = strtoupper($sizeParts[2]);
            $multiplier = match ($unit) {
                'KB' => 1024,
                'MB' => 1024 ** 2,
                'GB' => 1024 ** 3,
                'TB' => 1024 ** 4,
                'PB' => 1024 ** 5,
                default => 1,
            };
            return max(0, (int) round($value * $multiplier));
        };
        $normalizeFilename = static function (string $filename, string $url): string {
            $path = (string) parse_url($url, PHP_URL_PATH);
            $name = trim(urldecode(basename($path)));
            if ($name === '') $name = trim($filename);
            $name = str_replace(["\\", '/', "\r", "\n", "\t"], '_', $name);
            $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
            if ($name === '') $name = 'file.nsp';
            return $name;
        };
        $files = [];
        $titledb = [];
        foreach ($games as $game) {
            if (!is_array($game)) continue;
            $url = trim((string) ($game['url'] ?? ''));
            if ($url === '') continue;
            $titleId = strtoupper(trim((string) ($game['title'] ?? '')));
            $name = trim((string) ($game['name'] ?? ''));
            $size = $parseSizeToBytes($game['size'] ?? null);
            $filename = $normalizeFilename($name, $url);
            $fileEntry = ['url' => $url . '#' . $filename];
            if ($size > 0) $fileEntry['size'] = $size;
            $files[] = $fileEntry;
            if ($titleId !== '' && !isset($titledb[$titleId])) {
                $meta = ['id' => $titleId, 'name' => $name !== '' ? $name : $filename];
                if ($size > 0) $meta['size'] = $size;
                $titledb[$titleId] = $meta;
            }
        }
        $payload = [
            'files' => $files,
            'directories' => [],
            'titledb' => (object) $titledb,
            'success' => 'Bem vindo a Hobbit',
        ];
        return $tinfoilDrm->responseFromPayload($payload, 'hobbit.tfl');
    })->name('hobbit.public');

    Route::get('/', [DashboardController::class, 'index'])
        ->middleware(['log.tinfoil', 'tinfoil.auth'])
        ->name('home');

    Route::get('/privacy', [DashboardController::class, 'privacy'])->name('privacy');
    Route::get('/terms', [DashboardController::class, 'terms'])->name('terms');
    Route::view('/legal/discord-bot/privacy', 'site.discord-bot-privacy')->name('discord.bot.privacy');
    Route::view('/legal/discord-bot/terms', 'site.discord-bot-terms')->name('discord.bot.terms');
    Route::get('/how-it-works', [DashboardController::class, 'howItWorks'])->name('site.how-it-works');
    Route::get('/transparencia', [DashboardController::class, 'transparency'])->name('site.transparency');
    Route::get('/tutorials/switch-guides', [TutorialController::class, 'switchGuides'])
        ->middleware('safe.console')
        ->name('tutorials.switch');
    Route::get('/tutorials/app-para-switch', [TutorialController::class, 'switchApp'])
        ->name('tutorials.switch.app');
    Route::get('/security', [DashboardController::class, 'security'])->name('site.security');
    Route::get('/faq', [DashboardController::class, 'faq'])->name('site.faq');
    Route::get('/switch', [DashboardController::class, 'switchHub'])->name('site.switch.hub');
    Route::get('/switch/history', [DashboardController::class, 'switchHistory'])->name('site.switch.history');
    Route::get('/switch/stats', [DashboardController::class, 'switchStats'])->name('site.switch.stats');
    Route::get('/switch/safe-links', [DashboardController::class, 'switchSafeLinks'])->name('site.switch.safe-links');
    Route::get('/tools', [DashboardController::class, 'tools'])->name('site.tools');
    Route::get('/guides/nsp-for-nro', [DashboardController::class, 'guideNspForNro'])
        ->middleware('safe.console')
        ->name('site.guide.nsp-nro');
    Route::get('/guides/retroarch-rom-setup', [DashboardController::class, 'guideRetroarchRomSetup'])
        ->middleware('safe.console')
        ->name('site.guide.retroarch');
    Route::get('/ideas', [DashboardController::class, 'ideas'])->name('site.ideas');
    Route::get('/cheats', [CheatController::class, 'publicIndex'])
        ->middleware('safe.console')
        ->name('cheats.public');
    Route::get('/cheats/game/{titleid}', [CheatController::class, 'detail'])
        ->middleware('safe.console')
        ->name('cheats.detail');
    Route::get('/translations', [TranslationController::class, 'publicIndex'])
        ->middleware('safe.console')
        ->name('translations.public');
    Route::get('/mods', [\App\Http\Controllers\HomebrewModPackController::class, 'publicIndex'])
        ->middleware('safe.console')
        ->name('mods.public');
    Route::get('/mods/title/{titleId}', [\App\Http\Controllers\HomebrewModPackController::class, 'publicByTitleId'])
        ->middleware('safe.console')
        ->name('mods.public.title');
    Route::get('/mods/pack/{pack}', [\App\Http\Controllers\HomebrewModPackController::class, 'publicShow'])
        ->middleware('safe.console')
        ->name('mods.public.show');
    Route::get('/legal/use-policy', [DashboardController::class, 'usePolicy'])->name('site.use-policy');
    Route::get('/u/{user}/badges', [UserController::class, 'publicBadges'])->name('user.badges.public');

    // Upload de saves (se realmente público)
    Route::post('/save-upload', [SaveUploadController::class, 'saveUpload']);
    Route::post('/save-upload/smart', [SaveUploadController::class, 'uploadSmartWeb'])->name('save.upload.smart.web');

    // ===== Doação Pública =====
    Route::get('/contribute', [MercadoPaymentController::class, 'publicDonatePage'])->name('donate.public');
    Route::get('/plans', [MercadoPaymentController::class, 'plansPage'])->name('plans.index');
    Route::post('/donate/mercado', [MercadoPaymentController::class, 'donateWithMercado'])->name('donate.mercado');
    Route::get('/donate/callback', [MercadoPaymentController::class, 'donateCallback'])->name('donate.mercado.callback');

    // ===== Doação Stripe =====
    Route::post('/donate/stripe', [\App\Http\Controllers\StripePaymentController::class, 'donateWithStripe'])->name('donate.stripe');
    Route::get('/donate/stripe/success', [\App\Http\Controllers\StripePaymentController::class, 'success'])->name('donate.stripe.success');
});

/*
|--------------------------------------------------------------------------
| Rotas autenticadas
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'XSS'])->group(function () {
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/creator/dashboard', [CreatorDashboardController::class, 'index'])->name('creator.dashboard');

    // NPHome — "Pokémon Home" do NPShop (MVP). Opera sobre saves legíveis (JKSV/Drive).
    Route::get('/nphome', [\App\Http\Controllers\HomeController::class, 'index'])->name('nphome.index');
    Route::get('/nphome/box', [\App\Http\Controllers\HomeController::class, 'box'])->name('nphome.box');
    Route::post('/nphome/import-all', [\App\Http\Controllers\HomeController::class, 'importAll'])->name('nphome.import-all');
    Route::post('/nphome/sync', [\App\Http\Controllers\HomeController::class, 'syncAll'])->name('nphome.sync');
    Route::get('/nphome/timeline', [\App\Http\Controllers\HomeController::class, 'timeline'])->name('nphome.timeline');
    Route::post('/nphome/export', [\App\Http\Controllers\HomeController::class, 'export'])->name('nphome.export');
    Route::view('/nphome/tutorial', 'nphome.tutorial')->name('nphome.tutorial');
    Route::get('/bandwidth', [BandwidthController::class, 'index'])->name('bandwidth.index');
    Route::get('/app-updates', [HbAppReleasePortalController::class, 'index'])->name('app-updates.index');
    Route::get('/admin/users/summary', [UserSummaryController::class, 'index'])->name('users.summary');

    // Autenticação do Companion App via Browser
    Route::get('/auth/companion/login', [\App\Http\Controllers\CompanionAuthController::class, 'promptLogin'])->name('companion.login.prompt');
    Route::post('/auth/companion/approve', [\App\Http\Controllers\CompanionAuthController::class, 'approveLogin'])->name('companion.login.approve');

    // ===== Integração Google Drive (Picker + processamento) =====
    Route::get('/storage/google/connect', [GoogleDriveController::class, 'redirectToGoogle'])->name('google.storage.login');
    Route::get('/storage/google/callback', [GoogleDriveController::class, 'handleGoogleCallback'])->name('google.storage.callback');

    // Atualiza/renova o access_token usado pelo Picker
    Route::post('/update-token', [GoogleDriveController::class, 'updateToken'])->name('google.update-token');

    // Status / progresso (polling)
    Route::get('/jobs/{jobId}', [JobStatusController::class, 'show'])
        ->where('jobId', '[A-Za-z0-9\-\_]+')
        ->name('jobs.show');
    Route::get('/jobs-active', [JobStatusController::class, 'active'])
        ->name('jobs.active');

    // Cancelamento
    Route::post('/jobs/{jobId}/cancel', [JobStatusController::class, 'cancel'])
        ->where('jobId', '[A-Za-z0-9\-\_]+')
        ->name('jobs.cancel');

// routes/web.php
    Route::get('/google/drives', [\App\Http\Controllers\GoogleDriveController::class, 'listDrives'])
        ->middleware('auth')
        ->name('google.drives.list');
    Route::get('/drive/picker/config', [GoogleDriveController::class, 'pickerConfig'])->name('drive.picker.config');

    Route::get('/google/folders', [\App\Http\Controllers\GoogleDriveController::class, 'listFolders'])
        ->middleware('auth')
        ->name('google.folders.browse');
    Route::get('/google/folders/list', [GoogleDriveController::class, 'listUserFolders'])->name('google.folders.list');
    Route::delete('/google/folders/{folderId}', [GoogleDriveController::class, 'deleteUserFolder'])->name('google.folders.delete');

// já existentes (ou sugeridos antes)
    Route::post('/google/process-folder', [\App\Http\Controllers\GoogleDriveController::class, 'processFolder'])
        ->middleware('auth')
        ->name('google.process.folder');
// Enfileirar varredura de uma pasta
// Enfileirar processamento de arquivos selecionados
    Route::post('/google/files/enqueue-selected', [GoogleDriveController::class, 'processFiles'])
        ->name('google.files.enqueueSelected');

    Route::post('/google/folders/{folderId}/enqueue', [\App\Http\Controllers\GoogleDriveController::class, 'enqueueFolderFiles'])
        ->middleware('auth')
        ->name('google.folders.enqueue');

    // ===== Integração Microsoft OneDrive =====
    Route::get('/storage/onedrive/connect', [OneDriveController::class, 'redirectToOneDrive'])->name('onedrive.storage.login');
    Route::get('/storage/onedrive/callback', [OneDriveController::class, 'handleOneDriveCallback'])->name('onedrive.storage.callback');
    Route::post('/auth/onedrive/disconnect', [OneDriveController::class, 'disconnectOneDrive'])->name('onedrive.storage.disconnect');
    Route::get('/onedrive/folders', [OneDriveController::class, 'listFolders'])->name('onedrive.folders.list');
    Route::post('/onedrive/process-folder', [OneDriveController::class, 'processFolder'])->name('onedrive.process.folder');

    // ===== Perfil (vínculo perfil<->conta Nintendo, código+QR) =====
    Route::get('/perfil', [ProfileController::class, 'index'])->name('profiles.index');
    Route::get('/perfil/vincular', [ProfileWebController::class, 'form'])->name('profiles.link.form');
    Route::post('/perfil/vincular', [ProfileWebController::class, 'approve'])->name('profiles.link.approve');
    Route::get('/perfil/vincular/qr', [ProfileWebController::class, 'qrAuto'])->name('profiles.link.qrauth');
    Route::get('/perfil/vincular/status', [ProfileWebController::class, 'status'])->name('profiles.link.status');
    Route::delete('/perfil/{profile}', [ProfileController::class, 'unlink'])->name('profiles.unlink');
    Route::patch('/perfil/{profile}', [ProfileController::class, 'rename'])->name('profiles.rename');

    // ===== Dispositivo (QR/device approval) =====
    Route::get('/device', [DeviceWebController::class, 'form'])->name('device.form');
    Route::get('/scan-console', [DeviceWebController::class, 'scanPage'])->name('device.scan');
    Route::post('/device', [DeviceWebController::class, 'approve'])->name('device.approve');
    Route::get('/device/qrauth', [DeviceWebController::class, 'qrAuto'])->name('device.qrauth');
    Route::patch('/devices/{id}/deauthorize', [DeviceCodeController::class, 'deauthorize'])
        ->name('devices.deauthorize');

    Route::patch('/devices/{id}/authorize', [DeviceCodeController::class, 'authorizeDevice'])
        ->name('devices.authorize');
    // novo alias para casar com o form do modal:
    Route::post('/device', [DeviceWebController::class, 'approve'])
        ->name('devices.approve.alias');
    // Excluir (soft por padrão). Se enviar ?force=1, faz hard delete.
    Route::delete('/devices/{id}', [DeviceCodeController::class, 'destroy'])
        ->name('devices.destroy');
    Route::get('/devices/{id}/profile', [DeviceCodeController::class, 'editProfile'])
        ->name('devices.edit-profile');
    Route::patch('/devices/{id}/profile', [DeviceCodeController::class, 'updateProfile'])
        ->name('devices.update-profile');
    Route::patch('/devices', [DeviceCodeController::class, 'updateProfileFallback'])
        ->name('devices.update-profile.fallback');
    Route::get('/devices/install-queue/status', [DeviceCodeController::class, 'installQueueStatus'])
        ->name('devices.install-queue.status');
    Route::get('/devices/{deviceId}/installed-games', [DeviceCodeController::class, 'installedGames'])
        ->middleware('auth')
        ->name('devices.installed-games');
    Route::post('/consoles/sysmodule/install/queue', [SysmoduleInstallQueueController::class, 'enqueue'])
        ->middleware('auth')
        ->name('consoles.sysmodule.install.queue');
    Route::post('/consoles/sysmodule/install/queue/delete', [SysmoduleInstallQueueController::class, 'enqueueDelete'])
        ->middleware('auth')
        ->name('consoles.sysmodule.install.queue.delete');
    Route::post('/consoles/sysmodule/install/queue/cancel', [SysmoduleInstallQueueController::class, 'cancel'])
        ->middleware('auth')
        ->name('consoles.sysmodule.install.queue.cancel');
    Route::post('/consoles/sysmodule/install/queue/clear-finished', [SysmoduleInstallQueueController::class, 'clearFinished'])
        ->middleware('auth')
        ->name('consoles.sysmodule.install.queue.clear-finished');
    // ===== CRUDs/Recursos =====
    Route::resource('user', UserController::class)->parameters(['user' => 'id']);
    Route::resource('permission', PermissionController::class)->parameters(['permission' => 'id']);
    Route::resource('game', GameController::class)->parameters(['game' => 'id']);
    Route::get('/offers', [MarketplaceOfferController::class, 'index'])->name('offers.index');
    Route::get('/offers/monitoring', [MarketplaceWatchController::class, 'index'])->name('offers.monitoring.index');
    Route::post('/offers/monitoring', [MarketplaceWatchController::class, 'store'])->name('offers.monitoring.store');
    Route::post('/offers/monitoring/import-defaults', [MarketplaceWatchController::class, 'importDefaults'])->name('offers.monitoring.import-defaults');
    Route::put('/offers/monitoring/{watch}', [MarketplaceWatchController::class, 'update'])->name('offers.monitoring.update');
    Route::delete('/offers/monitoring/{watch}', [MarketplaceWatchController::class, 'destroy'])->name('offers.monitoring.destroy');
        Route::get('/support/tickets', [\App\Http\Controllers\SupportTicketController::class, 'index'])->name('support.tickets.index');
        Route::post('/support/tickets', [\App\Http\Controllers\SupportTicketController::class, 'store'])->name('support.tickets.store');
        Route::get('/support/tickets/{ticket}', [\App\Http\Controllers\SupportTicketController::class, 'show'])->name('support.tickets.show');
        Route::post('/support/tickets/{ticket}/reply', [\App\Http\Controllers\SupportTicketController::class, 'reply'])->name('support.tickets.reply');
    Route::get('/game/{game}/detail-modal', [GameController::class, 'detailModal'])->name('game.detail-modal');
    Route::post('/game/{game}/age-rating', [GameController::class, 'updateAgeRating'])->name('game.age-rating.update');
    Route::post('/game/{game}/purchase-links', [GameController::class, 'storePurchaseLink'])->name('game.purchase-links.store');
    Route::delete('/game/{game}/purchase-links/{purchaseLink}', [GameController::class, 'destroyPurchaseLink'])->name('game.purchase-links.destroy');
    Route::resource('gamefolder', GameFolderController::class)->parameters(['gamefolder' => 'id']);
    // Hub de perfil do jogador (antes do resource para não colidir com save/{save}).
    Route::get('/save/perfil', [SaveController::class, 'profile'])->name('save.profile');
    Route::resource('save', SaveController::class);
    // [modelo torrent] CRUD de usuarios Tinfoil REMOVIDO junto com a tela em
    // Ajustes. As tabelas tinfoil_users/tinfoil_resources continuam intactas e o
    // TinfoilUserController segue no repo -- basta religar as rotas para retomar.
    // NAO removido: /index.tfl, /hobbit e os endpoints de download, que usam o
    // middleware tinfoil.auth mas servem o download geral, nao so o Tinfoil.
    Route::get('/save/{save}/remover', [SaveController::class, 'confirmDestroy'])->name('save.confirm-destroy');
    Route::get('/save/{id}/download', [SaveController::class, 'download'])->name('save.download');
    Route::post('/save/verify-cloud', [SaveController::class, 'verifyCloudBackups'])->name('save.verify-cloud');
    Route::post('/save/verify-cloud/all', [SaveController::class, 'verifyCloudBackupsAll'])->name('save.verify-cloud.all');
    Route::delete('/save/verify-cloud/list', [SaveController::class, 'clearVerificationList'])->name('save.verify-cloud.clear');
    Route::get('/save-web/download', [SaveUploadController::class, 'download'])
        ->name('save.downloadWeb');

    Route::get('/games/none', [GameController::class, 'hbindexdebug'])
        ->name('game.index.listing');
    // Envio de torrent ABERTO a comunidade. Fica no grupo autenticado: e preciso
    // estar logado para contribuir (o torrent e creditado ao usuario e conta para
    // os selos), mas NAO exige admin. O usuario ve so o formulario e a confirmacao
    // do proprio envio -- historico e catalogo seguem restritos ao painel admin.
    Route::get('/enviar-torrent', [\App\Http\Controllers\CommunityTorrentController::class, 'create'])
        ->name('community.torrents.create');
    // throttle apertado: o import e caro (parse + 3 camadas de casamento + escrita)
    // e um zip pode trazer centenas de torrents por request.
    Route::post('/enviar-torrent', [\App\Http\Controllers\CommunityTorrentController::class, 'store'])
        ->middleware('throttle:10,10')
        ->name('community.torrents.store');

    Route::get('/community/mural', [\App\Http\Controllers\PostController::class, 'index'])->name('posts.index');
    Route::get('/community/mural/publicar', [\App\Http\Controllers\PostController::class, 'create'])->name('posts.create');
    Route::post('/community/posts', [\App\Http\Controllers\PostController::class, 'store'])->name('posts.store');
    Route::get('/community/posts/{post}', [\App\Http\Controllers\PostController::class, 'show'])->name('posts.show');
    Route::patch('/community/posts/{post}', [\App\Http\Controllers\PostController::class, 'update'])->name('posts.update');
    Route::post('/community/posts/{post}/announcement', [\App\Http\Controllers\PostController::class, 'toggleAnnouncement'])->name('posts.announcement');
    Route::post('/community/posts/{post}/discord-resend', [\App\Http\Controllers\PostController::class, 'resendDiscord'])->name('posts.discord.resend');
    Route::delete('/community/posts/{post}', [\App\Http\Controllers\PostController::class, 'destroy'])->name('posts.destroy');
    Route::post('/community/posts/{post}/comment', [\App\Http\Controllers\PostController::class, 'comment'])->name('posts.comment');
    Route::post('/community/posts/{post}/repost', [\App\Http\Controllers\PostController::class, 'repost'])->name('posts.repost');
    Route::post('/community/comments/{comment}/like', [\App\Http\Controllers\PostController::class, 'toggleCommentLike'])->name('posts.comment-like');
    Route::post('/community/posts/{post}/like', [\App\Http\Controllers\PostController::class, 'toggleLike'])->name('posts.like');
    Route::post('/community/users/{user}/follow', [\App\Http\Controllers\PostController::class, 'toggleFollow'])->name('posts.follow');
    Route::post('/community/users/{user}/follow-requests/{follow}/approve', [\App\Http\Controllers\PostController::class, 'approveFollowRequest'])->name('posts.follow-requests.approve');
    Route::delete('/community/users/{user}/follow-requests/{follow}', [\App\Http\Controllers\PostController::class, 'destroyFollowRequest'])->name('posts.follow-requests.destroy');
    Route::post('/community/users/{user}/mute', [\App\Http\Controllers\PostController::class, 'muteUser'])->name('posts.mute');
    Route::delete('/community/users/{user}/mute', [\App\Http\Controllers\PostController::class, 'unmuteUser'])->name('posts.unmute');
    Route::post('/community/users/{user}/block', [\App\Http\Controllers\PostController::class, 'blockUser'])->name('posts.block');
    Route::delete('/community/users/{user}/block', [\App\Http\Controllers\PostController::class, 'unblockUser'])->name('posts.unblock');
    Route::post('/community/users/{user}/follow-notifications', [\App\Http\Controllers\PostController::class, 'toggleFollowNotifications'])->name('posts.follow-notifications');
    Route::get('/community/mural/{user}', [\App\Http\Controllers\PostController::class, 'user'])->name('posts.user');

    // Hub social: reações no feed de atividade + página de amigos.
    Route::post('/community/activity/{event}/react', [\App\Http\Controllers\ActivityController::class, 'toggleReaction'])->name('activity.react');
    Route::get('/community/activity/feed', [\App\Http\Controllers\ActivityController::class, 'feed'])->name('activity.feed');
    Route::get('/community/social', [\App\Http\Controllers\ActivityController::class, 'board'])->name('social.index');
    Route::get('/community/amigos', [\App\Http\Controllers\PostController::class, 'friends'])->name('friends.index');
    // Adicionar por código online (SW-XXXX-XXXX-XXXX). Throttle porque o código é adivinhável
    // por força bruta (12 dígitos) — sem limite, dá pra varrer a base inteira.
    Route::post('/community/amigos/codigo', [\App\Http\Controllers\PostController::class, 'addFriendByCode'])
        ->middleware('throttle:12,1')->name('friends.add-code');
    Route::post('/community/amigos/visibilidade', [\App\Http\Controllers\PostController::class, 'updateDiscovery'])
        ->name('friends.discovery');
    // Busca ao vivo (dropdown) + amizade. "Seguir" continua sendo ação do mural (posts.follow).
    Route::get('/community/amigos/buscar', [\App\Http\Controllers\PostController::class, 'searchPeople'])
        ->middleware('throttle:60,1')->name('friends.search');
    Route::post('/community/amigos/solicitar/{user}', [\App\Http\Controllers\PostController::class, 'sendFriendRequest'])
        ->name('friends.request');
    Route::post('/community/amigos/aceitar/{follow}', [\App\Http\Controllers\PostController::class, 'acceptFriend'])
        ->name('friends.accept');
    Route::get('/jogador/{user}', [\App\Http\Controllers\PlayerProfileController::class, 'show'])->name('player.profile');
    Route::get('/descobrir', [\App\Http\Controllers\DiscoverController::class, 'index'])->name('discover.index');
    Route::get('/lista-de-desejos', [\App\Http\Controllers\WishlistController::class, 'index'])->name('wishlist.index');
    Route::post('/lista-de-desejos/toggle', [\App\Http\Controllers\WishlistController::class, 'toggle'])->name('wishlist.toggle');
    Route::get('/em-breve', [\App\Http\Controllers\UpcomingController::class, 'index'])->name('upcoming.index');
    Route::get('/community/inbox', [SocialInboxController::class, 'index'])->name('inbox.index');
    Route::get('/community/inbox/{user}', [SocialInboxController::class, 'show'])->name('inbox.show');
    Route::post('/community/inbox/{user}', [SocialInboxController::class, 'store'])->name('inbox.store');
    Route::get('/community/cheats', [CheatController::class, 'manage'])
        ->middleware('safe.console')
        ->name('cheats.index');
    Route::get('/community/translations', [TranslationController::class, 'manage'])
        ->middleware('safe.console')
        ->name('translations.index');
    Route::get('/cheats/manage', [CheatController::class, 'manage'])
        ->middleware('safe.console')
        ->name('cheats.manage');
    Route::get('/cheats/create', [CheatController::class, 'create'])
        ->middleware('safe.console')
        ->name('cheats.create');
    Route::get('/translations/manage', [TranslationController::class, 'manage'])
        ->middleware('safe.console')
        ->name('translations.manage');
    Route::get('/translations/create', [TranslationController::class, 'create'])
        ->middleware('safe.console')
        ->name('translations.create');
    Route::post('/translations/analyze', [TranslationController::class, 'analyze'])
        ->middleware('safe.console')
        ->name('translations.analyze');
    Route::post('/translations/analyze/chunk', [TranslationController::class, 'analyzeChunk'])
        ->middleware('safe.console')
        ->name('translations.analyze.chunk');
    Route::post('/translations/analyze/complete', [TranslationController::class, 'analyzeComplete'])
        ->middleware('safe.console')
        ->name('translations.analyze.complete');
    Route::post('/cheats', [CheatController::class, 'store'])
        ->middleware('safe.console')
        ->name('cheats.store');
    Route::post('/cheats/analyze', [CheatController::class, 'analyzeUpload'])
        ->middleware('safe.console')
        ->name('cheats.analyze');
    Route::get('/cheats/tools/games', [CheatController::class, 'searchGames'])
        ->middleware('safe.console')
        ->name('cheats.tools.games');
    Route::get('/cheats/tools/builds', [CheatController::class, 'titleBuilds'])
        ->middleware('safe.console')
        ->name('cheats.tools.builds');
    Route::post('/translations', [TranslationController::class, 'store'])
        ->middleware('safe.console')
        ->name('translations.store');
    Route::post('/translations/import-b2/enqueue', [TranslationController::class, 'enqueueB2Import'])
        ->middleware('safe.console')
        ->name('translations.import-b2.enqueue');
    Route::post('/translations/{translation}/publish', [TranslationController::class, 'publish'])
        ->middleware('safe.console')
        ->name('translations.publish');
    Route::post('/translations/publish-all', [TranslationController::class, 'publishAll'])
        ->middleware('safe.console')
        ->name('translations.publish-all');
    Route::patch('/translations/{translation}', [TranslationController::class, 'update'])
        ->middleware('safe.console')
        ->name('translations.update');
    Route::get('/translations/{translation}/detalhe', [TranslationController::class, 'detail'])
        ->middleware('safe.console')
        ->name('translations.detail');
    Route::delete('/translations/{translation}', [TranslationController::class, 'destroy'])
        ->middleware('safe.console')
        ->name('translations.destroy');
    Route::delete('/translations/titleid/{titleid}', [TranslationController::class, 'destroyByTitleId'])
        ->where('titleid', '[A-Fa-f0-9]{16}')
        ->middleware('safe.console')
        ->name('translations.destroy-by-titleid');
    Route::post('/translations/{translation}/publish', [TranslationController::class, 'publish'])
        ->middleware('safe.console')
        ->name('translations.publish');
    Route::post('/translations/publish-all', [TranslationController::class, 'publishAll'])
        ->middleware('safe.console')
        ->name('translations.publish-all');
    Route::patch('/translations/{translation}', [TranslationController::class, 'update'])
        ->middleware('safe.console')
        ->name('translations.update');
    Route::delete('/translations/{translation}', [TranslationController::class, 'destroy'])
        ->middleware('safe.console')
        ->name('translations.destroy');
    Route::delete('/translations/titleid/{titleid}', [TranslationController::class, 'destroyByTitleId'])
        ->where('titleid', '[A-Fa-f0-9]{16}')
        ->middleware('safe.console')
        ->name('translations.destroy-by-titleid');
    Route::post('/cheats/{cheat}/validate', [CheatController::class, 'validateCheat'])
        ->middleware('safe.console')
        ->name('cheats.validate');
    Route::post('/cheats/sync-cheatslips/{titleId}', [CheatController::class, 'syncCheatSlips'])
        ->middleware('safe.console')
        ->name('cheats.sync-cheatslips');

    // Perfil
    Route::post('/account/update', [UserController::class, 'updateAccount'])->name('update.account');
    Route::post('/account/{id}/password', [UserController::class, 'updatePassword'])->name('update.password');

    // ===== Mercado Pago (Sync Only for Auth) =====
    Route::get('/donate/sync', [MercadoPaymentController::class, 'syncDonations'])->name('donate.sync');

    // ===== Ações diversas =====

    Route::get('profile', [UserController::class, 'profile'])->name('profile');
    Route::post('account/subscription/cancel', [\App\Http\Controllers\SubscriptionController::class, 'cancel'])->name('subscription.cancel');
    Route::delete('privacy/erase', [UserController::class, 'erasePrivacy'])->name('privacy.erase');
    Route::get('account/delete', [UserController::class, 'confirmAccountDeletion'])->name('account.delete.confirm');
    Route::delete('account/delete', [UserController::class, 'destroyOwnAccount'])->name('account.delete');
    Route::post('profile/discord/sync', [UserController::class, 'syncDiscordRoles'])->name('profile.discord.sync');
    Route::post('profile/referral/apply', [UserController::class, 'applyReferralCode'])->name('profile.referral.apply');
    Route::get('referral/connect/{code}', [UserController::class, 'connectReferralByUrl'])->name('referral.connect');
    Route::post('profile/badges/primary', [UserController::class, 'updatePrimaryBadge'])->name('profile.badges.primary');
    Route::get('/change/mode', [UserController::class, 'changeMode'])->name('change.mode');
    Route::any('user-reset-password/{id}', [UserController::class, 'employeePassword'])->name('user.reset');
    Route::post('user-reset-password/{id}', [UserController::class, 'employeePasswordReset'])->name('user.password.update');

    Route::get('/users/create-ftp', [FtpController::class, 'createFtpForExistingUsers'])->name('users.create-ftp');

    // Comando de atualização de metadados de jogos (artisan)
    Route::post('/update-game-data', function () {
        Artisan::call('games:update-data');
        return redirect()->back()->with('success', 'Jogos sendo atualizados!');
    })->name('update-game-data');

    Route::get('/devices', [DeviceCodeController::class, 'index'])->name('devices.index');
    Route::get('/devices/add', [DeviceCodeController::class, 'addConsoleForm'])->name('devices.add');
    Route::patch('/devices/{id}/deauthorize', [DeviceCodeController::class, 'deauthorize'])
        ->name('devices.deauthorize')
        ->middleware('auth');

    // Settings
    Route::get('/settings', [\App\Http\Controllers\SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [\App\Http\Controllers\SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/save-sanitize/run', [\App\Http\Controllers\SettingsController::class, 'runSaveSanitizeNow'])->name('settings.save-sanitize.run');
    Route::post('/settings/wipe-games', [\App\Http\Controllers\SettingsController::class, 'wipeGames'])->name('settings.wipe-games');
    Route::post('/settings/wipe-saves', [\App\Http\Controllers\SettingsController::class, 'wipeSaves'])->name('settings.wipe-saves');
    Route::post('/settings/download-saves', [\App\Http\Controllers\SettingsController::class, 'downloadAllSaves'])->name('settings.download-saves');
    Route::post('/settings/2fa/setup', [\App\Http\Controllers\SettingsController::class, 'setupAuthenticator'])->name('settings.2fa.setup');
    Route::post('/settings/2fa/enable', [\App\Http\Controllers\SettingsController::class, 'enableAuthenticator'])->name('settings.2fa.enable');
    Route::post('/settings/2fa/disable', [\App\Http\Controllers\SettingsController::class, 'disableAuthenticator'])->name('settings.2fa.disable');
    Route::get('/push-notifications/pull', [\App\Http\Controllers\PushNotificationController::class, 'pull'])->name('push.pull');
    Route::get('/push-notifications/{id}/go', [\App\Http\Controllers\PushNotificationController::class, 'go'])->name('push.go');
    Route::post('/push-notifications/{id}/read', [\App\Http\Controllers\PushNotificationController::class, 'read'])->name('push.read');
    Route::get('/notifications', [NotificationCenterController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationCenterController::class, 'read'])->name('notifications.read');
    Route::post('/notifications/announcements/{id}/read', [NotificationCenterController::class, 'readAnnouncement'])->name('notifications.announcements.read');
    Route::get('/notifications/announcements/{id}/open', [NotificationCenterController::class, 'openAnnouncement'])->name('notifications.announcements.open');
    Route::post('/notifications/read-all', [NotificationCenterController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/push-subscriptions', [\App\Http\Controllers\PushSubscriptionController::class, 'store'])->name('push.subscriptions.store');
    Route::delete('/push-subscriptions', [\App\Http\Controllers\PushSubscriptionController::class, 'destroy'])->name('push.subscriptions.destroy');
    Route::get('/social/ads/{ad}/click', [SocialAdminController::class, 'click'])->name('social.ads.click');

    // Google Drive
    Route::get('/auth/google', [GoogleDriveController::class, 'redirectToGoogle'])->name('google.login');
    Route::get('/auth/google/callback', [GoogleDriveController::class, 'handleGoogleCallback'])->name('google.callback');
    Route::post('/auth/google/revoke', [GoogleDriveController::class, 'revokeGoogle'])->name('google.revoke'); // Note: Revoke logic might need careful implementation
    Route::post('/google/process-folder', [GoogleDriveController::class, 'processFolder'])->name('google.process.folder');
    Route::post('/google/process-files', [GoogleDriveController::class, 'processFiles'])->name('google.process.files');
    Route::get('/google/picker-config', [GoogleDriveController::class, 'pickerConfig'])->name('google.picker.config');
    Route::get('/google/files', [GameController::class, 'index'])->name('google.files');

    // OneDrive
    Route::get('/auth/onedrive', [OneDriveController::class, 'redirectToOneDrive'])->name('onedrive.login');
    Route::get('/auth/onedrive/callback', [OneDriveController::class, 'handleOneDriveCallback'])->name('onedrive.callback');
    Route::post('/auth/onedrive/disconnect', [OneDriveController::class, 'disconnectOneDrive'])->name('onedrive.disconnect');
    Route::get('/onedrive/folders', [OneDriveController::class, 'listFolders'])->name('onedrive.folders.list');
    Route::get('/onedrive/browse', [OneDriveController::class, 'browseFolders'])->name('onedrive.folders.browse');

    // Biblioteca Comunitária
    Route::get('/community/games', [\App\Http\Controllers\GameShareController::class, 'community'])->name('shares.community');
    Route::get('/community/premium', [\App\Http\Controllers\GameShareController::class, 'premium'])->name('shares.premium');
    Route::get('/community/game-requests', [GameRequestController::class, 'index'])->name('games.requests.index');
    Route::post('/community/game-requests', [GameRequestController::class, 'store'])->name('games.requests.store');
    Route::post('/community/game-requests/{game}/report-download', [GameRequestController::class, 'reportDownloadIssue'])->name('games.requests.report-download');
    Route::post('/community/game-requests/{gameRequest}/complete', [GameRequestController::class, 'markCompleted'])->name('games.requests.complete');
    Route::post('/community/game-requests/{gameRequest}/link-premium', [GameRequestController::class, 'linkPremiumGame'])->name('games.requests.link-premium');
    Route::post('/community/game-requests/{gameRequest}/reopen', [GameRequestController::class, 'reopen'])->name('games.requests.reopen');
    Route::get('/community/game-requests/premium-search', [GameRequestController::class, 'searchPremiumGames'])->name('games.requests.premium-search');
    Route::get('/community/games/{titleId}/detail-modal', [\App\Http\Controllers\GameShareController::class, 'communityDetailModal'])->name('shares.community.detail-modal');
    Route::get('/community/premium/{titleId}/detail-modal', [\App\Http\Controllers\GameShareController::class, 'premiumDetailModal'])->name('shares.premium.detail-modal');
    Route::get('/community/games/{titleId}', [\App\Http\Controllers\GameShareController::class, 'communityDetailPage'])->name('shares.community.show');
    Route::get('/community/premium/{titleId}', [\App\Http\Controllers\GameShareController::class, 'premiumDetailPage'])->name('shares.premium.show');
    // Colecao pessoal: vincula/desvincula um titleid do catalogo em user_titles.
    // Nao copia arquivo nem cria linha em games.
    Route::post('/community/games/{shareId}/add', [\App\Http\Controllers\GameShareController::class, 'addToLibrary'])
        ->where('shareId', '[A-Fa-f0-9]{16}')
        ->middleware('throttle:60,1')
        ->name('shares.add-to-library');
    Route::delete('/community/games/{titleId}/remove', [\App\Http\Controllers\GameShareController::class, 'removeFromLibrary'])
        ->where('titleId', '[A-Fa-f0-9]{16}')
        ->middleware('throttle:60,1')
        ->name('shares.remove-from-library');
    // Admin Area
    Route::group(['prefix' => 'admin', 'middleware' => ['auth', 'XSS', 'admin.access'], 'as' => 'admin.'], function () {
        Route::get('/', [\App\Http\Controllers\AdminController::class, 'index'])->name('dashboard');
        Route::get('/governance/access', [\App\Http\Controllers\AdminController::class, 'governanceAccess'])->name('governance.access');
        Route::get('/governance/access/{user}/edit', [\App\Http\Controllers\AdminController::class, 'governanceAccessEdit'])->name('governance.access.edit');
        Route::post('/governance/access', [\App\Http\Controllers\AdminController::class, 'assignGovernanceAccess'])->name('governance.access.assign');
        Route::get('/finance', [\App\Http\Controllers\AdminController::class, 'financeDashboard'])->name('finance.dashboard');
        Route::get('/donors-report', [\App\Http\Controllers\AdminController::class, 'donorReport'])->name('donors.report');
        Route::get('/premium-download-quotas', [\App\Http\Controllers\AdminController::class, 'premiumDownloadQuotas'])->name('premium-download-quotas');
        Route::post('/premium-download-quotas/rebalance', [\App\Http\Controllers\AdminController::class, 'rebalancePremiumDownloadQuotas'])->name('premium-download-quotas.rebalance');
        Route::get('/users', [\App\Http\Controllers\AdminController::class, 'users'])->name('users.index');
        Route::get('/games/manage', [\App\Http\Controllers\AdminController::class, 'gamesManage'])->name('games.manage');
        Route::get('/games/local', [\App\Http\Controllers\AdminController::class, 'localGames'])->name('games.local');
        Route::post('/games/{gameId}/verify-provider', [\App\Http\Controllers\AdminController::class, 'verifyGameProvider'])->name('games.verify-provider');
        // Ferramenta de gerência de catálogo — lacunas de backend (toggle/bulk/rechunk/metadado).
        Route::post('/catalog/games/bulk', [\App\Http\Controllers\AdminController::class, 'bulkGames'])->name('catalog.games.bulk');
        Route::post('/catalog/games/{game}/toggle-active', [\App\Http\Controllers\AdminController::class, 'toggleGameActive'])->name('catalog.games.toggle-active');
        Route::post('/catalog/games/{game}/rechunk', [\App\Http\Controllers\AdminController::class, 'rechunkGame'])->name('catalog.games.rechunk');
        Route::patch('/integrity/games/{gameId}/metadata', [\App\Http\Controllers\AdminController::class, 'updateGameMetadata'])->name('integrity.games.metadata');
        Route::get('/users/phantoms', [\App\Http\Controllers\AdminController::class, 'phantomUsers'])->name('users.phantoms');
        Route::get('/users/{id}/{section?}', [\App\Http\Controllers\AdminController::class, 'userShow'])
            ->where('section', 'account|consoles|games|saves|shares|donations|badges|folders')
            ->name('users.show');
        Route::patch('/users/{id}/account', [\App\Http\Controllers\AdminController::class, 'updateUserAccount'])->name('users.account.update');
        Route::delete('/users/{id}/account', [\App\Http\Controllers\AdminController::class, 'destroyUserAccount'])->name('users.account.destroy');
        Route::post('/users/grants/premium-global', [\App\Http\Controllers\AdminController::class, 'grantPremiumGlobal'])->name('users.grants.premium-global');
        Route::patch('/users/{id}/toggle-status', [\App\Http\Controllers\AdminController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::patch('/users/{userId}/consoles/{consoleId}', [\App\Http\Controllers\AdminController::class, 'updateUserConsole'])->name('users.consoles.update');
        Route::delete('/users/{userId}/consoles/{consoleId}', [\App\Http\Controllers\AdminController::class, 'destroyUserConsole'])->name('users.consoles.destroy');
        Route::patch('/users/{userId}/games/{gameId}', [\App\Http\Controllers\AdminController::class, 'updateUserGame'])->name('users.games.update');
        Route::delete('/users/{userId}/games/{gameId}', [\App\Http\Controllers\AdminController::class, 'destroyUserGame'])->name('users.games.destroy');
        Route::post('/integrity/games/{gameId}/assets', [\App\Http\Controllers\AdminController::class, 'updateIntegrityGameAssets'])->name('integrity.games.assets.update');
        Route::get('/integrity/games/{gameId}/source-check', [\App\Http\Controllers\AdminController::class, 'integritySourceCheck'])->name('integrity.games.source-check');
        Route::get('/integrity/games/{gameId}/edit', [\App\Http\Controllers\AdminController::class, 'integrityGameMetadataEdit'])->name('integrity.games.edit');
        Route::post('/integrity/romfs-icons/rebuild-80', [\App\Http\Controllers\AdminController::class, 'rebuildRomfsIcons80'])->name('integrity.romfs-icons.rebuild-80');
        Route::patch('/users/{userId}/saves/{saveId}', [\App\Http\Controllers\AdminController::class, 'updateUserSave'])->name('users.saves.update');
        Route::delete('/users/{userId}/saves/{saveId}', [\App\Http\Controllers\AdminController::class, 'destroyUserSave'])->name('users.saves.destroy');
        Route::patch('/users/{userId}/folders/{folderId}', [\App\Http\Controllers\AdminController::class, 'updateUserFolder'])->name('users.folders.update');
        Route::delete('/users/{userId}/folders/{folderId}', [\App\Http\Controllers\AdminController::class, 'destroyUserFolder'])->name('users.folders.destroy');
        Route::patch('/users/{userId}/donations/{donationId}', [\App\Http\Controllers\AdminController::class, 'updateUserDonation'])->name('users.donations.update');
        Route::delete('/users/{userId}/donations/{donationId}', [\App\Http\Controllers\AdminController::class, 'destroyUserDonation'])->name('users.donations.destroy');
        Route::patch('/users/{userId}/shares/{shareId}', [\App\Http\Controllers\AdminController::class, 'updateUserShare'])->name('users.shares.update');
        Route::delete('/users/{userId}/shares/{shareId}', [\App\Http\Controllers\AdminController::class, 'destroyUserShare'])->name('users.shares.destroy');
        Route::post('/users/{userId}/badges', [\App\Http\Controllers\AdminController::class, 'attachUserBadge'])->name('users.badges.attach');
        Route::delete('/users/{userId}/badges/{badgeId}', [\App\Http\Controllers\AdminController::class, 'detachUserBadge'])->name('users.badges.detach');
        Route::patch('/users/{userId}/badges/primary', [\App\Http\Controllers\AdminController::class, 'setUserPrimaryBadge'])->name('users.badges.primary');
        Route::get('/settings', [\App\Http\Controllers\AdminController::class, 'settings'])->name('settings');
        Route::get('/infra/storage', [\App\Http\Controllers\AdminController::class, 'infraStorage'])->name('infra.storage');
        Route::get('/infra/retroarch-forwarder', [RetroarchForwarderController::class, 'index'])->name('infra.retroarch-forwarder.index');
        Route::get('/infra/retroarch-forwarder/suggest-metadata', [RetroarchForwarderController::class, 'suggestMetadata'])->name('infra.retroarch-forwarder.suggest-metadata');
        Route::post('/infra/retroarch-forwarder/core-upload', [RetroarchForwarderController::class, 'uploadCore'])->name('infra.retroarch-forwarder.core-upload');
        Route::post('/infra/retroarch-forwarder/build', [RetroarchForwarderController::class, 'build'])->name('infra.retroarch-forwarder.build');
        Route::get('/infra/storage/queues/metrics', [\App\Http\Controllers\AdminController::class, 'infraStorageQueueMetrics'])->name('infra.storage.queues.metrics');
        Route::post('/infra/storage/mirror-providers', [\App\Http\Controllers\AdminController::class, 'updateInfraStorageMirrorProviders'])->name('infra.storage.mirror-providers.update');
        Route::post('/settings', [\App\Http\Controllers\AdminController::class, 'updateSettings'])->name('settings.update');
        Route::post('/settings/lock-month', [\App\Http\Controllers\AdminController::class, 'lockDonationMonth'])->name('settings.lock-month');
        Route::get('/settings-mail', [\App\Http\Controllers\AdminController::class, 'mailTemplates'])->name('settings.mail');
        Route::post('/settings-mail', [\App\Http\Controllers\AdminController::class, 'updateMailTemplates'])->name('settings.mail.update');
        Route::post('/settings-mail/send', [\App\Http\Controllers\AdminController::class, 'sendMailTemplate'])->name('settings.mail.send');
        Route::get('/maintenance', [\App\Http\Controllers\AdminController::class, 'maintenance'])->name('maintenance.index');
        Route::post('/maintenance/run', [\App\Http\Controllers\AdminController::class, 'runMaintenanceAction'])->name('maintenance.run');
        Route::get('/infra/storage/b2/suggest', [\App\Http\Controllers\AdminController::class, 'suggestB2Titles'])->name('infra.storage.b2.suggest');
        Route::get('/infra/storage/b2/title/{titleId}', [\App\Http\Controllers\AdminController::class, 'fetchB2TitleDetail'])->name('infra.storage.b2.detail');
        Route::post('/infra/storage/b2/import-single', [\App\Http\Controllers\AdminController::class, 'importB2Single'])->name('infra.storage.b2.import-single');
        Route::post('/infra/storage/b2/uploader/start', [B2MultipartUploadController::class, 'start'])->name('infra.storage.b2.uploader.start');
        Route::post('/infra/storage/b2/uploader/sign-part', [B2MultipartUploadController::class, 'signPart'])->name('infra.storage.b2.uploader.sign-part');
        Route::post('/infra/storage/b2/uploader/complete', [B2MultipartUploadController::class, 'complete'])->name('infra.storage.b2.uploader.complete');
        Route::post('/infra/storage/b2/uploader/abort', [B2MultipartUploadController::class, 'abort'])->name('infra.storage.b2.uploader.abort');
        Route::post('/infra/storage/b2/uploader/reprocess', [B2MultipartUploadController::class, 'reprocess'])->name('infra.storage.b2.uploader.reprocess');
        Route::get('/app-updates/users/search', [HbAppUpdateAdminController::class, 'searchUsers'])->name('app-updates.users.search');
        Route::get('/app-updates', [HbAppUpdateAdminController::class, 'index'])->name('app-updates.index');
        Route::post('/app-updates/releases', [HbAppUpdateAdminController::class, 'storeRelease'])->name('app-updates.releases.store');
        Route::patch('/app-updates/releases/{release}', [HbAppUpdateAdminController::class, 'updateRelease'])->name('app-updates.releases.update');
        Route::post('/app-updates/homebrewupdate/build', [HbAppUpdateAdminController::class, 'homebrewUpdateBuild'])->name('app-updates.homebrewupdate.build');
        Route::post('/app-updates/import-github', [HbAppUpdateAdminController::class, 'importFromGithub'])->name('app-updates.import-github');
        Route::post('/app-updates/beta/min-supported', [HbAppUpdateAdminController::class, 'updateActiveBetaMinVersion'])->name('app-updates.beta.min-supported');
        Route::post('/app-updates/beta-access', [HbAppUpdateAdminController::class, 'storeBetaAccess'])->name('app-updates.beta-access.store');
        Route::patch('/app-updates/beta-access/{betaAccess}', [HbAppUpdateAdminController::class, 'updateBetaAccess'])->name('app-updates.beta-access.update');
        Route::delete('/app-updates/beta-access/{betaAccess}', [HbAppUpdateAdminController::class, 'destroyBetaAccess'])->name('app-updates.beta-access.destroy');
        Route::get('/mod-packs', [\App\Http\Controllers\Admin\HbModPackAdminController::class, 'index'])->name('mod-packs.index');
        Route::post('/mod-packs', [\App\Http\Controllers\Admin\HbModPackAdminController::class, 'store'])->name('mod-packs.store');
        Route::patch('/mod-packs/{pack}/toggle', [\App\Http\Controllers\Admin\HbModPackAdminController::class, 'toggle'])->name('mod-packs.toggle');
        Route::post('/mod-packs/sync', [\App\Http\Controllers\Admin\HbModPackAdminController::class, 'sync'])->name('mod-packs.sync');
        Route::delete('/mod-packs/{pack}', [\App\Http\Controllers\Admin\HbModPackAdminController::class, 'destroy'])->name('mod-packs.destroy');
        Route::post('/backups/database/run', [\App\Http\Controllers\AdminController::class, 'runDatabaseBackup'])->name('backups.database.run');
        Route::post('/import-b2', [\App\Http\Controllers\AdminController::class, 'importB2'])->name('import-b2');
        Route::post('/import-b2-only-new', [\App\Http\Controllers\AdminController::class, 'importB2OnlyNew'])->name('import-b2-only-new');
        Route::get('/catalog/operations', [\App\Http\Controllers\AdminController::class, 'catalogOperations'])->name('catalog.operations');
        Route::get('/catalog/curation', [\App\Http\Controllers\Admin\CatalogCurationController::class, 'index'])->name('catalog.curation');
        Route::post('/catalog/curation/requests/{gameRequest}/dm', [\App\Http\Controllers\Admin\CatalogCurationController::class, 'dm'])->name('catalog.curation.dm');
        Route::get('/catalog/forwarders', [ForwarderAdminController::class, 'index'])->name('catalog.forwarders.index');
        Route::get('/catalog/forwarders/create', [ForwarderAdminController::class, 'create'])->name('catalog.forwarders.create');
        Route::post('/catalog/forwarders', [ForwarderAdminController::class, 'store'])->name('catalog.forwarders.store');
        Route::get('/catalog/forwarders/{id}/edit', [ForwarderAdminController::class, 'edit'])->name('catalog.forwarders.edit');
        Route::put('/catalog/forwarders/{id}', [ForwarderAdminController::class, 'update'])->name('catalog.forwarders.update');
        Route::post('/catalog/forwarders/{id}/reapply', [ForwarderAdminController::class, 'reapply'])->name('catalog.forwarders.reapply');
        Route::delete('/catalog/forwarders/{id}', [ForwarderAdminController::class, 'destroy'])->name('catalog.forwarders.destroy');
        Route::post('/catalog/sync-forwarders', [\App\Http\Controllers\AdminController::class, 'syncForwardersProgress'])->name('catalog.sync-forwarders');
        Route::post('/catalog/enrich-forwarders', [\App\Http\Controllers\AdminController::class, 'enrichForwardersProgress'])->name('catalog.enrich-forwarders');
        Route::post('/catalog/enrich-switch-igdb', [\App\Http\Controllers\AdminController::class, 'enrichSwitchIgdbProgress'])->name('catalog.enrich-switch-igdb');
        Route::post('/catalog/cache-images', [\App\Http\Controllers\AdminController::class, 'cacheGameImagesProgress'])->name('catalog.cache-images');
        Route::post('/catalog/assets/upload', [\App\Http\Controllers\AdminController::class, 'uploadCatalogAssets'])->name('catalog.assets.upload');
        Route::post('/catalog/manual-source', [\App\Http\Controllers\AdminController::class, 'storeCatalogManualSource'])->name('catalog.manual-source');
        Route::post('/catalog/sync-eshop', [\App\Http\Controllers\AdminController::class, 'syncNintendoEshopProgress'])->name('catalog.sync-eshop');
        Route::post('/catalog/analyze-tinfoil', [\App\Http\Controllers\AdminController::class, 'analyzeTinfoilProgress'])->name('catalog.analyze-tinfoil');
        Route::post('/push-notifications/broadcast', [\App\Http\Controllers\PushNotificationController::class, 'broadcast'])->name('push.broadcast');
        Route::get('/push-subscriptions', [\App\Http\Controllers\PushSubscriptionController::class, 'adminIndex'])->name('push.subscriptions.index');
        Route::delete('/push-subscriptions/{id}', [\App\Http\Controllers\PushSubscriptionController::class, 'adminDestroy'])->name('push.subscriptions.remove');
        Route::get('/social', [SocialAdminController::class, 'index'])->name('social.dashboard');
        Route::post('/social/ads', [SocialAdminController::class, 'storeAd'])->name('social.ads.store');
        Route::put('/social/ads/{ad}', [SocialAdminController::class, 'updateAd'])->name('social.ads.update');
        Route::delete('/social/ads/{ad}', [SocialAdminController::class, 'destroyAd'])->name('social.ads.destroy');
        Route::get('/support/tickets', [\App\Http\Controllers\Admin\SupportTicketController::class, 'index'])->name('support.tickets.index');
        Route::post('/support/tickets/batch-archive', [\App\Http\Controllers\Admin\SupportTicketController::class, 'batchDestroy'])->name('support.tickets.batch-destroy');
        Route::get('/support/tickets/{ticket}', [\App\Http\Controllers\Admin\SupportTicketController::class, 'show'])->name('support.tickets.show');
        Route::patch('/support/tickets/{ticket}', [\App\Http\Controllers\Admin\SupportTicketController::class, 'update'])->name('support.tickets.update');
        Route::post('/support/tickets/{ticket}/close', [\App\Http\Controllers\Admin\SupportTicketController::class, 'close'])->name('support.tickets.close');
        Route::delete('/support/tickets/{ticket}', [\App\Http\Controllers\Admin\SupportTicketController::class, 'destroy'])->name('support.tickets.destroy');
        Route::post('/support/tickets/{ticket}/confirm-donation', [\App\Http\Controllers\Admin\SupportTicketController::class, 'confirmDonation'])->name('support.tickets.confirm-donation');
        Route::post('/support/tickets/{ticket}/reply', [\App\Http\Controllers\Admin\SupportTicketController::class, 'reply'])->name('support.tickets.reply');
        Route::post('/games/cache-images', [\App\Http\Controllers\AdminController::class, 'cacheGameImages'])->name('games.cache-images');
        // /admin/torrents agora É o repositório de torrents do catálogo (enviar,
        // publicar e verificar fontes). O painel antigo era a ingestão
        // qBittorrent -> B2, que morreu junto com a conta B2; ele continua
        // acessível em /admin/torrents/ingest-legacy enquanto não for removido.
        Route::get('/torrents', [\App\Http\Controllers\Admin\GameTorrentController::class, 'index'])
            ->name('torrents.index');
        Route::get('/torrents/ingest-legacy', [\App\Http\Controllers\Admin\TorrentController::class, 'index'])
            ->name('torrents.ingest-legacy');
        Route::get('/torrents/feed', [\App\Http\Controllers\Admin\TorrentController::class, 'feed'])
            ->name('torrents.feed');
        Route::post('/torrents/upload', [\App\Http\Controllers\Admin\TorrentController::class, 'upload'])
            ->name('torrents.upload');
        Route::post('/torrents/sync', [\App\Http\Controllers\Admin\TorrentController::class, 'syncNow'])
            ->name('torrents.sync');
        Route::post('/torrents/archive-completed', [\App\Http\Controllers\Admin\TorrentController::class, 'archiveCompleted'])
            ->name('torrents.archive-completed');
        Route::post('/torrents/bulk', [\App\Http\Controllers\Admin\TorrentController::class, 'bulk'])
            ->name('torrents.bulk');
        Route::get('/torrents/{id}/files', [\App\Http\Controllers\Admin\TorrentController::class, 'files'])
            ->name('torrents.files');
        Route::post('/torrents/{id}/files', [\App\Http\Controllers\Admin\TorrentController::class, 'setFiles'])
            ->name('torrents.files.set');
        Route::post('/torrents/{id}/retry', [\App\Http\Controllers\Admin\TorrentController::class, 'retry'])
            ->name('torrents.retry');
        Route::post('/torrents/{id}/archive', [\App\Http\Controllers\Admin\TorrentController::class, 'archive'])
            ->name('torrents.archive');
        Route::post('/torrents/{id}/restore', [\App\Http\Controllers\Admin\TorrentController::class, 'restoreArchive'])
            ->name('torrents.restore');
        Route::delete('/torrents/{id}', [\App\Http\Controllers\Admin\TorrentController::class, 'destroy'])
            ->name('torrents.destroy');

        // Repositório de torrents do catálogo (o que o console baixa). Distinto do
        // painel /admin/torrents, que é a ingestão via qBittorrent.
        Route::get('/catalog/torrents', [\App\Http\Controllers\Admin\GameTorrentController::class, 'index'])
            ->name('catalog.torrents.index');
        Route::post('/catalog/torrents', [\App\Http\Controllers\Admin\GameTorrentController::class, 'store'])
            ->name('catalog.torrents.store');
        Route::post('/catalog/torrents/{id}/toggle', [\App\Http\Controllers\Admin\GameTorrentController::class, 'toggle'])
            ->name('catalog.torrents.toggle');
        Route::post('/catalog/torrents/{id}/republish', [\App\Http\Controllers\Admin\GameTorrentController::class, 'republish'])
            ->name('catalog.torrents.republish');
        Route::post('/catalog/torrents/{id}/health', [\App\Http\Controllers\Admin\GameTorrentController::class, 'health'])
            ->name('catalog.torrents.health');
        Route::delete('/catalog/torrents/{id}', [\App\Http\Controllers\Admin\GameTorrentController::class, 'destroy'])
            ->name('catalog.torrents.destroy');

        // Titledb catalog
        Route::get('/titledb/catalog', [\App\Http\Controllers\Admin\TitledbCatalogController::class, 'index'])
            ->name('titledb.catalog');
        Route::post('/titledb/sync', [\App\Http\Controllers\Admin\TitledbCatalogController::class, 'sync'])
            ->name('titledb.sync');
        Route::post('/titledb/sync-enrich', [\App\Http\Controllers\Admin\TitledbCatalogController::class, 'syncEnrich'])
            ->name('titledb.sync-enrich');
        Route::post('/titledb/import', [\App\Http\Controllers\Admin\TitledbCatalogController::class, 'importTitle'])->name('titledb.import');
    });
});
