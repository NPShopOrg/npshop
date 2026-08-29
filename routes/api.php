<?php

use App\Http\Controllers\AuthApiController;
use App\Http\Controllers\DeviceCodeController;
use App\Http\Controllers\ProfileLinkController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\ProxyDownloadController;
use App\Http\Controllers\GoogleDriveController;
use App\Http\Controllers\HbDownloadAccountingController;
use App\Http\Controllers\DownloadAuthorizationController;
use App\Http\Controllers\ReportBrokenGameController;
use App\Http\Controllers\RetroRomSaveController;
use App\Http\Controllers\SaveUploadController;
use App\Http\Controllers\DeviceErrorController;
use App\Http\Controllers\DeviceLogController;
use App\Http\Controllers\HbDiagnosticTicketController;
use App\Http\Controllers\LdnRelayApiController;
use App\Http\Controllers\LdnRelayAssignmentController;
use App\Http\Controllers\LdnRelaySwitchLanPlayAuthController;
use App\Http\Controllers\SysmoduleInstallController;
use App\Http\Controllers\HbSaveActivationController;
use App\Http\Controllers\HbNintendoAccountController;
use App\Http\Controllers\HbNexSocialController;
use App\Http\Controllers\HomebrewCheatController;
use App\Http\Controllers\HomebrewTranslationController;
use App\Http\Controllers\HomebrewAppUpdateController;
use App\Http\Controllers\HomebrewModPackController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ConsoleStateController;
use App\Http\Controllers\CompanionAuthController;
use App\Http\Controllers\CommunityGameSubmitController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\LocalNspController;
use App\Http\Controllers\NimNcaController;
use App\Http\Controllers\BcatController;
use App\Http\Controllers\NspNcaProxyController;

/*
|--------------------------------------------------------------------------
| NIM MITM — NCA streaming + content map (sem auth, acessado pelo Switch)
|--------------------------------------------------------------------------
*/
Route::get('/nim-nca/{titleId}/{contentId}', [NimNcaController::class, 'stream']);
Route::get('/nim-content-map/{titleId}',     [NimNcaController::class, 'contentMap']);
Route::get('/nps-manifest/{titleId}',        [NimNcaController::class, 'npsManifest']);
Route::get('/nsp-nca-proxy/{contentId}', [NspNcaProxyController::class, 'stream'])
    ->where('contentId', '[A-Fa-f0-9]{32}')
    ->middleware('signed')
    ->name('nsp-nca.proxy');
Route::get('/local-nsp',                     [LocalNspController::class, 'serve']);

/*
|--------------------------------------------------------------------------
| BCAT — planning do Splatoon 2 (console + emulador, MESMO endpoint)
|--------------------------------------------------------------------------
|
| O cliente do console e o cliente de emulador baixam daqui o mesmo zip.
| Sem auth: o Prelude nao manda token, e isto e conteudo de rotacao.
|
*/
Route::get('/bcat/{titleId}', [BcatController::class, 'download'])
    ->where('titleId', '[0-9A-Fa-f]{16}')
    ->name('bcat.download');

/*
|--------------------------------------------------------------------------
| AUTH (SEM BLOQUEIO)
|--------------------------------------------------------------------------
*/

Route::prefix('auth')->group(function () {

    Route::post('login', [AuthApiController::class, 'loginEmailPassword']);
    Route::post('device/start', [DeviceCodeController::class, 'start']);
    Route::post('device/poll', [DeviceCodeController::class, 'poll']);
    Route::post('device/status', [DeviceCodeController::class, 'status']);
    Route::post('device/check', [DeviceCodeController::class, 'status']);
    // Self-service deauthorize: the device unbinds itself from whatever account it
    // is linked to (used-console resale — the new owner can clear the previous
    // owner's account from the console itself).
    Route::post('device/deauthorize', [DeviceCodeController::class, 'selfDeauthorize'])
        ->middleware('throttle:20,1');

    Route::get('device/user-code-status', [DeviceCodeController::class, 'userCodeStatus'])
        ->name('device.user_code_status');

    Route::get('device/qrcode/{user_code}', [DeviceCodeController::class, 'qrcode'])
        ->where('user_code', '[A-Za-z0-9\-]+');

    // Autenticação do Companion App via Browser (Polling)
    Route::post('companion/status', [CompanionAuthController::class, 'checkStatus']);

    // Vínculo de PERFIL (código + QR, estilo Nintendo). Espelha device/*.
    Route::post('profile/start', [ProfileLinkController::class, 'start']);
    Route::post('profile/poll', [ProfileLinkController::class, 'poll']);
    Route::get('profile/qrcode/{user_code}', [ProfileLinkController::class, 'qrcode'])
        ->where('user_code', '[A-Za-z0-9\-]+');
});

/*
|--------------------------------------------------------------------------
| DEBUG
|--------------------------------------------------------------------------
*/

Route::get('/debug/sniffer/{fileId}', [GoogleDriveController::class, 'debugSniffer']);
Route::get('/pipeline/update-manifest', [PipelineController::class, 'updateManifest'])->name('pipeline.update-manifest');

/*
|--------------------------------------------------------------------------
| HB / NPSHOP API
|--------------------------------------------------------------------------
*/

Route::prefix('hb')->middleware('hb.errors')->group(function () {

    Route::match(['put', 'post'], 'saves/upload', [SaveUploadController::class, 'upload']);
    Route::get('saves', [SaveUploadController::class, 'index']);
    Route::get('saves/latest', [SaveUploadController::class, 'downloadLatest']);
    Route::delete('saves/{id}', [SaveUploadController::class, 'destroy']);
    Route::get('saves/list', [SaveUploadController::class, 'listCloudBackups']);
    Route::get('saves/{id}/download', [SaveUploadController::class, 'downloadById']);

    // NSO OLSC — cloud save nativo do Switch (relay opaco, perk premium). Chamado pelo MITM.
    Route::match(['put', 'post'], 'saves/olsc/upload', [\App\Http\Controllers\OlscSaveController::class, 'upload']);
    Route::get('saves/olsc/latest', [\App\Http\Controllers\OlscSaveController::class, 'latest']);
    Route::get('saves/olsc/list', [\App\Http\Controllers\OlscSaveController::class, 'list']);
    Route::get('saves/olsc/{id}/download', [\App\Http\Controllers\OlscSaveController::class, 'download'])->name('hb.saves.olsc.download');
    Route::delete('saves/olsc/{id}', [\App\Http\Controllers\OlscSaveController::class, 'destroy']);

    Route::match(['put', 'post'], 'retro/saves/upload', [RetroRomSaveController::class, 'upload']);
    Route::get('retro/saves', [RetroRomSaveController::class, 'index']);
    Route::get('retro/saves/latest', [RetroRomSaveController::class, 'latest']);
    Route::get('retro/saves/{id}/download', [RetroRomSaveController::class, 'download']);
    Route::delete('retro/saves/{id}', [RetroRomSaveController::class, 'destroy']);

    // NPGuard — backup de NAND no B2 (multipart presigned, bytes DIRETO console->B2). Gate: plano Mario+.
    Route::post('nand/backups/start', [\App\Http\Controllers\HbNandBackupController::class, 'start']);
    Route::post('nand/backups/sign-part', [\App\Http\Controllers\HbNandBackupController::class, 'signPart']);
    Route::post('nand/backups/sign-parts', [\App\Http\Controllers\HbNandBackupController::class, 'signParts']);
    Route::post('nand/backups/complete', [\App\Http\Controllers\HbNandBackupController::class, 'complete']);
    Route::post('nand/backups/abort', [\App\Http\Controllers\HbNandBackupController::class, 'abort']);
    Route::get('nand/backups', [\App\Http\Controllers\HbNandBackupController::class, 'list']);
    Route::post('nand/backups/restore', [\App\Http\Controllers\HbNandBackupController::class, 'restore']);
    Route::delete('nand/backups', [\App\Http\Controllers\HbNandBackupController::class, 'destroy']);
    // Alias POST p/ delete: o client homebrew (Http) não tem verbo DELETE.
    Route::post('nand/backups/delete', [\App\Http\Controllers\HbNandBackupController::class, 'destroy']);

    // Serve o .torrent publicado para o console (transporte por torrent).
    Route::get('torrent/{id}', [\App\Http\Controllers\Admin\GameTorrentController::class, 'download'])
        ->whereNumber('id')->name('hb.torrent.file');

    Route::get('games', [GameController::class, 'hbindex'])->name('hb.games.index');
    Route::get('community/games', [GameController::class, 'hbindexCommunity'])->name('hb.community.games.index');
    Route::get('premium/games', [GameController::class, 'hbindexPremium'])->name('hb.premium.games.index');

    // VGC library: dado o device_id do console (did Nintendo 60->00), devolve os title_ids Switch da
    // biblioteca pessoal (user_titles) do dono do console. Chamado internamente pelo relay/app
    // (nim_shop.js) p/ popular os cards do VGC com a biblioteca real do usuário.
    Route::get('vgc-library', function (\Illuminate\Http\Request $request) {
        $did = strtoupper(trim($request->query('did', '')));
        if (!preg_match('/^[0-9A-F]{16}$/', $did)) {
            return response()->json(['titleids' => [], 'user_id' => null]);
        }
        $cs = \Illuminate\Support\Facades\DB::table('console_states')
            ->where('device_id', $did)->first();
        if (!$cs || !$cs->user_id) {
            return response()->json(['titleids' => [], 'user_id' => null]);
        }
        $tids = \Illuminate\Support\Facades\DB::table('user_titles')
            ->where('user_id', $cs->user_id)->pluck('titleid')
            ->filter(fn ($t) => preg_match('/^01[0-9A-Fa-f]{14}$/', (string) $t))
            ->map(fn ($t) => strtoupper((string) $t))->values();
        return response()->json(['titleids' => $tids, 'user_id' => $cs->user_id]);
    })->name('hb.vgc.library');

    // DOWNLOAD GAME → LIMITA PROCESSAMENTO
    Route::get('games/download/{id}', [ProxyDownloadController::class, 'downloadGame'])
        ->name('hb.games.download');

    Route::post('google/token', [GoogleDriveController::class, 'updateTokenviaSwitch'])
        ->name('hb.google.updateToken');

    Route::post('games/ticket', [GameController::class, 'ticket']);
    Route::post('community/games/ticket', [GameController::class, 'ticketCommunity'])->name('hb.community.games.ticket');
    Route::post('premium/games/ticket', [GameController::class, 'ticketPremium'])->name('hb.premium.games.ticket');

    // STREAM → LIMITA PROCESSAMENTO
    Route::get('games/file/{fileId}', [GameController::class, 'stream'])
        ->name('hb.file.stream');

    Route::post('device/auth', [DeviceCodeController::class, 'validateDevice']);
    Route::post('device-errors', [DeviceErrorController::class, 'store'])
        ->name('hb.device-errors.store');
    Route::post('support/diagnostic-ticket', [HbDiagnosticTicketController::class, 'store'])
        ->name('hb.support.diagnostic-ticket');
    Route::post('device-logs', [DeviceLogController::class, 'store'])
        ->name('hb.device-logs.store')
        ->middleware('throttle:device-logs');

    Route::get('updates', [GameController::class, 'hbUpdates']);
    Route::get('dlcs', [GameController::class, 'hbDlcs']);
    Route::post('content/status', [GameController::class, 'hbContentStatus'])
        ->name('hb.content.status');
    Route::post('content/updates/status', [GameController::class, 'hbUpdatesStatus'])
        ->name('hb.content.updates.status');
    Route::post('content/dlcs/status', [GameController::class, 'hbDlcsStatus'])
        ->name('hb.content.dlcs.status');
    Route::get('content/cheats', [HomebrewCheatController::class, 'resolve'])
        ->name('hb.content.cheats.index');
    Route::post('content/cheats/status', [HomebrewCheatController::class, 'status'])
        ->name('hb.content.cheats.status');
    Route::get('content/translations', [HomebrewTranslationController::class, 'resolve'])
        ->name('hb.content.translations.index');
    Route::post('content/translations/status', [HomebrewTranslationController::class, 'status'])
        ->name('hb.content.translations.status');
    Route::get('content/mods', [HomebrewModPackController::class, 'index'])
        ->name('hb.content.mods.index');
    Route::post('content/mods/status', [HomebrewModPackController::class, 'status'])
        ->name('hb.content.mods.status');
    Route::get('cheats/resolve', [HomebrewCheatController::class, 'resolve'])
        ->name('hb.cheats.resolve');
    Route::post('cheats/status', [HomebrewCheatController::class, 'status'])
        ->name('hb.cheats.status');
    Route::get('translations/resolve', [HomebrewTranslationController::class, 'resolve'])
        ->name('hb.translations.resolve');
    Route::post('translations/status', [HomebrewTranslationController::class, 'status'])
        ->name('hb.translations.status');
    Route::get('translations/download/{translation}', [HomebrewTranslationController::class, 'download'])
        ->name('hb.translations.download');
    Route::get('app-update/check', [HomebrewAppUpdateController::class, 'check'])
        ->name('hb.app-update.check');
    Route::get('mods/resolve', [HomebrewModPackController::class, 'resolve'])
        ->name('hb.mods.resolve');
    Route::get('mods/list', [HomebrewModPackController::class, 'index'])
        ->name('hb.mods.list');
    Route::get('mods/download/{pack}', [HomebrewModPackController::class, 'download'])
        ->name('hb.mods.download');
    Route::post('mods/status', [HomebrewModPackController::class, 'status'])
        ->name('hb.mods.status');
    // Ativação de DLC via save (server-driven) — ver config/save-activation.php
    Route::get('save-activation/resolve', [HbSaveActivationController::class, 'resolve'])
        ->name('hb.save-activation.resolve');
    Route::post('save-activation/status', [HbSaveActivationController::class, 'status'])
        ->name('hb.save-activation.status');
    Route::post('save-activation/apply', [HbSaveActivationController::class, 'apply'])
        ->name('hb.save-activation.apply');

    // NPShop como autoridade de conta Nintendo — resolve conta por device (online/auth.js)
    Route::get('nintendo-account', [HbNintendoAccountController::class, 'resolve'])
        ->name('hb.nintendo-account.resolve');

    // Gate de acesso online (soft-launch): allowed = premium OU beta-tester (online/auth.js)
    Route::get('online-access', [HbNintendoAccountController::class, 'onlineAccess'])
        ->name('hb.online-access');

    // Gerador de conta (bundle de injeção): o NRO busca o MESMO material que os endpoints
    // servem — proxy pro gerador do online/auth.js (inject ≡ endpoint). mode=npshop-local =
    // perfil NPShop-nativo separado (por slot), p/ saves locais.
    Route::post('account/provision', [HbNintendoAccountController::class, 'provision'])
        ->middleware('throttle:30,1')->name('hb.account.provision');

    // Prepara o vínculo de PERFIL (account_uid) p/ a importação nativa: o NRO (que conhece o
    // perfil ativo) chama isto ANTES; o webview do applet exibe o QR/código pendente. Proxy p/
    // /npshop/plink/prepare do online/auth.js (profile-flow /api/auth/profile/*).
    Route::post('profile/link-prepare', [HbNintendoAccountController::class, 'linkPrepare'])
        ->middleware('throttle:30,1')->name('hb.profile.link-prepare');

    // Inventário: o NRO REPORTA os perfis injetados no console (account_uid -> naid/nsa/devacct),
    // pra o backend saber EXATAMENTE o que há em cada console (upsert Profile+conta+device-link).
    Route::post('profile/injected', [HbNintendoAccountController::class, 'reportInjected'])
        ->middleware('throttle:30,1')->name('hb.profile.injected');

    // Ponte social pro NEX server (Go): amigos (mútuo-aprovado via user_follows) + presença.
    // internal-secret gated; o Go troca nsa(16hex) pra evitar footgun de uint64 no PHP.
    Route::get('nex/friend-nsas', [HbNexSocialController::class, 'friendNsas'])->name('hb.nex.friend-nsas');
    Route::get('nex/account', [HbNexSocialController::class, 'accountExists'])->name('hb.nex.account'); // enforce: conta emitida?
    Route::post('nex/presence', [HbNexSocialController::class, 'setPresence'])->name('hb.nex.presence.set');
    Route::get('nex/presence', [HbNexSocialController::class, 'getPresence'])->name('hb.nex.presence.get');

    Route::post('install-queue/pull', [SysmoduleInstallController::class, 'pull'])
        ->middleware('throttle:sysmodule-pull');
    Route::post('install-queue/progress', [SysmoduleInstallController::class, 'progress'])
        ->middleware('throttle:sysmodule-progress');

    Route::get('access_token', [GoogleDriveController::class, 'deviceAccessToken']);
    Route::get('user-stats', [GameController::class, 'hbUserStats'])
        ->name('hb.user.stats');
    Route::get('libraries/status', [GameController::class, 'hbLibraryStatus'])
        ->name('hb.libraries.status');
    Route::match(['put', 'post'], 'set-premium-library', [GameController::class, 'hbuserPremiumLibrary'])->name('hb.user.premiumlib');

    Route::post('downloads/report', [HbDownloadAccountingController::class, 'report'])
        ->name('hb.downloads.report');
    Route::get('downloads/quota', [HbDownloadAccountingController::class, 'quota'])
        ->name('hb.downloads.quota');
});

Route::prefix('consoles')->group(function () {
    Route::get('ldn-relay/switch-lan-play-auth/{relayKey}', LdnRelaySwitchLanPlayAuthController::class);

    // Compat: alguns clientes antigos usam /api/consoles/auth.
    Route::post('auth', [DeviceCodeController::class, 'validateDevice']);
    Route::post('state/report', [ConsoleStateController::class, 'report']);
    Route::get('state', [ConsoleStateController::class, 'index']);
    Route::post('sysmodule/auth', [ConsoleStateController::class, 'sysmoduleAuth']);

    Route::prefix('ldn-relay')
        ->middleware('ldn.relay.key')
        ->group(function () {
            Route::post('heartbeat', [LdnRelayApiController::class, 'heartbeat']);
            Route::get('sessions', [LdnRelayApiController::class, 'sessions']);
            Route::post('sessions', [LdnRelayApiController::class, 'createSession']);
            Route::post('sessions/{session}/join', [LdnRelayApiController::class, 'joinSession']);
            Route::post('sessions/{session}/leave', [LdnRelayApiController::class, 'leaveSession']);
            Route::post('sessions/{session}/relay', [LdnRelayApiController::class, 'relay']);
            Route::get('sessions/{session}/poll', [LdnRelayApiController::class, 'poll']);
        });

    Route::post('ldn-relay/assignment/pull', [LdnRelayAssignmentController::class, 'pull'])
        ->middleware('throttle:sysmodule-pull');
    Route::post('sysmodule/install/progress', [SysmoduleInstallController::class, 'progress'])
        ->middleware('throttle:sysmodule-progress');
    Route::post('sysmodule/install/queue/pull', [SysmoduleInstallController::class, 'pull'])
        ->middleware('throttle:sysmodule-pull');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('ldn-relay/assignment/upsert', [LdnRelayAssignmentController::class, 'upsert']);
        Route::post('ldn-relay/assignment/clear', [LdnRelayAssignmentController::class, 'clear']);
        Route::post('sysmodule/install/enqueue', [SysmoduleInstallController::class, 'enqueue']);
    });
});

/*
|--------------------------------------------------------------------------
| WEBHOOK
|--------------------------------------------------------------------------
*/

Route::post('/webhook/mercadopago', [\App\Http\Controllers\DonationController::class, 'webhook']);
Route::post('/webhook/stripe', [\App\Http\Controllers\StripePaymentController::class, 'webhook']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/downloads/authorize', DownloadAuthorizationController::class);

    // Companion app: user info + community game submission
    Route::get('/auth/me', [CommunityGameSubmitController::class, 'me'])->name('auth.me');
    Route::post('/community/games/submit', [CommunityGameSubmitController::class, 'submit'])
        ->middleware('throttle:10,1')
        ->name('community.games.submit');

    // Contribution API (/api/contrib) — NPShopPipeline: 100% local, servidor só autoriza+promove.
    Route::get('/contrib/me', [\App\Http\Controllers\ContribController::class, 'me'])->name('contrib.me');
    Route::get('/contrib/submissions', [\App\Http\Controllers\ContribController::class, 'index'])->name('contrib.submissions.index');
    Route::post('/contrib/submissions', [\App\Http\Controllers\ContribController::class, 'store'])
        ->middleware('throttle:30,1')->name('contrib.submissions.store');
    Route::get('/contrib/submissions/{id}', [\App\Http\Controllers\ContribController::class, 'show'])->name('contrib.submissions.show');
    Route::post('/contrib/submissions/{id}/complete', [\App\Http\Controllers\ContribController::class, 'complete'])->name('contrib.submissions.complete');
    Route::post('/contrib/submissions/{id}/abort', [\App\Http\Controllers\ContribController::class, 'abort'])->name('contrib.submissions.abort');

    // Pipeline app: B2 upload credentials
    Route::get('/pipeline/b2-credentials', [PipelineController::class, 'b2Credentials'])
        ->name('pipeline.b2-credentials');
    Route::post('/pipeline/b2-revoke', [PipelineController::class, 'revokeB2'])->name('pipeline.b2-revoke');
    // prod.keys para o cliente autorizado (material sensível: throttle + auditoria no controller).
    Route::get('/pipeline/prod-keys', [PipelineController::class, 'prodKeys'])
        ->middleware('throttle:20,1')
        ->name('pipeline.prod-keys');
    Route::get('/pipeline/games', [PipelineController::class, 'games'])->name('pipeline.games');
    Route::get('/pipeline/games/{titleid}', [PipelineController::class, 'gameDetails'])->name('pipeline.games.details');
    Route::get('/pipeline/platform-games', [PipelineController::class, 'platformGames'])->name('pipeline.platform-games');
    Route::post('/pipeline/relink-b2', [PipelineController::class, 'relinkB2'])->name('pipeline.relink-b2');
    Route::post('/pipeline/b2-scan', [PipelineController::class, 'b2Scan'])->name('pipeline.b2-scan');
    // Cadastro direto (O(1) por título) — substitui o b2-scan como caminho de
    // registro; o scan fica só pra reconciliação manual.
    Route::post('/pipeline/register-title', [PipelineController::class, 'registerTitle'])
        ->name('pipeline.register-title');
    // Auditoria de graça: upload recusado ("já existe") vira relato de reparo do
    // conteúdo publicado — o cliente já tinha o NSP decodificado na mão.
    Route::post('/pipeline/report-repair', [PipelineController::class, 'reportRepair'])
        ->middleware('throttle:60,1')->name('pipeline.report-repair');
    Route::post('/pipeline/chunk-v3', [PipelineController::class, 'chunkV3'])->name('pipeline.chunk-v3');
    Route::post('/pipeline/finalize-upload', [PipelineController::class, 'finalizeUpload'])->name('pipeline.finalize-upload');
    Route::get('/pipeline/catalog-dashboard', [PipelineController::class, 'catalogDashboard'])->name('pipeline.catalog-dashboard');
    Route::post('/pipeline/action', [PipelineController::class, 'action'])->name('pipeline.action');
    Route::post('/pipeline/upload-image', [PipelineController::class, 'uploadImage'])->name('pipeline.upload-image');
    Route::get('/pipeline/vps-status', [PipelineController::class, 'vpsStatus'])->name('pipeline.vps-status');
    Route::post('/pipeline/cheatslips-sync', [PipelineController::class, 'cheatslipsSync'])->name('pipeline.cheatslips-sync');
});

Route::post('/games/{game}/report-broken', ReportBrokenGameController::class);

/*
|--------------------------------------------------------------------------
| API v1 (Sanctum) — consumida pelo app mobile (Flutter)
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('/user', [\App\Http\Controllers\Api\V1\MeController::class, 'user']);
    Route::post('/logout', [\App\Http\Controllers\Api\V1\MeController::class, 'logout']);
    Route::get('/library', [\App\Http\Controllers\Api\V1\MeController::class, 'library']);
    Route::get('/profile/{user}', [\App\Http\Controllers\Api\V1\MeController::class, 'profile']);

    Route::get('/discover', [\App\Http\Controllers\Api\V1\CatalogController::class, 'discover']);
    Route::get('/games', [\App\Http\Controllers\Api\V1\CatalogController::class, 'games']);
    Route::get('/games/{titleId}', [\App\Http\Controllers\Api\V1\CatalogController::class, 'game']);

    Route::get('/feed', [\App\Http\Controllers\Api\V1\FeedController::class, 'index']);
    Route::post('/activity/{event}/react', [\App\Http\Controllers\Api\V1\FeedController::class, 'react']);
});
