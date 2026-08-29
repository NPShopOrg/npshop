<?php

namespace App\Http\Controllers;

use App\Exceptions\QuotaExceededException;
use App\Models\DeviceCode;
use App\Models\Game;
use App\Models\Setting;
use App\Models\User;
use App\Contracts\FileProviderInterface;
use App\Services\DownloadAuthorizationService;
use App\Services\DownloadGrantIssuanceService;
use App\Services\DeviceAuth;
use App\Services\Storage\B2StorageProvider;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use App\Services\Storage\FileExistenceService;
use App\Services\GameMirrorService;
use App\Services\BandwidthQuotaService;
use App\Support\StorageProviderCatalog;
use App\Models\UsageWindow;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ProxyDownloadController extends Controller
{
    private const COMMUNITY_PROVIDERS = StorageProviderCatalog::COMMUNITY;
    private const B2_USER_AGENT = 'MonkeiFoil/2.4.2';
    private const PUBLIC_PREMIUM_TITLE_IDS = [
        '0100554023408000', // Pokemon FireRed (Switch forwarder)
    ];

    public function __construct(
        private GameMirrorService            $mirrorService,
        private DownloadAuthorizationService $downloadAuthorizationService,
        private DownloadGrantIssuanceService $downloadGrantIssuanceService,
        private BandwidthQuotaService        $bandwidthQuotaService,
    )
    {
    }

    public function downloadGame(Request $request, FileExistenceService $existenceService, int $id)
    {
        return $this->download($request, $existenceService, $id, 'game');
    }

    public function downloadUpdate(Request $request, FileExistenceService $existenceService, int $id)
    {
        return $this->download($request, $existenceService, $id, 'update');
    }

    public function downloadDlc(Request $request, FileExistenceService $existenceService, int $id)
    {
        return $this->download($request, $existenceService, $id, 'dlc');
    }

    public function downloadByTitleId(Request $request, FileExistenceService $existenceService, string $titleid)
    {
        $normalizedTitleId = strtoupper(trim($titleid));
        if (preg_match('/^[A-F0-9]{16}$/', $normalizedTitleId) !== 1) {
            return $this->downloadError($request, 404, 'file_not_found');
        }

        $downloaderUser = $this->resolveDownloaderUserFromRequest($request);
        $premiumMode = (bool)($downloaderUser?->isPremiumLibraryActiveOnConsole() ?? false);
        $providerPriority = $this->providerPriorityMapForTitleIdRouting($premiumMode);

        $candidates = Game::query()
            ->select(['id', 'storage_provider', 'user_id'])
            ->where('status', 'active')
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$normalizedTitleId])
            ->withCount([
                'shares as active_shares_count' => fn($q) => $q->where('is_active', true),
            ])
            ->get();

        if ($candidates->isEmpty()) {
            return $this->downloadError($request, 404, 'file_not_found');
        }

        $best = $candidates->sort(function ($left, $right) use ($providerPriority) {
            $leftShared = (int)($left->active_shares_count ?? 0) > 0 ? 0 : 1;
            $rightShared = (int)($right->active_shares_count ?? 0) > 0 ? 0 : 1;
            if ($leftShared !== $rightShared) {
                return $leftShared <=> $rightShared;
            }

            $leftProvider = StorageProviderCatalog::normalize((string)($left->storage_provider ?? ''));
            $rightProvider = StorageProviderCatalog::normalize((string)($right->storage_provider ?? ''));
            $leftRank = $providerPriority[$leftProvider] ?? 99;
            $rightRank = $providerPriority[$rightProvider] ?? 99;
            if ($leftRank !== $rightRank) {
                return $leftRank <=> $rightRank;
            }

            return ((int)$right->id) <=> ((int)$left->id);
        })->first();

        if (!$best) {
            return $this->downloadError($request, 404, 'file_unavailable');
        }

        Log::info('download_by_titleid_selected_source', [
            'titleid' => $normalizedTitleId,
            'selected_game_id' => (int)$best->id,
            'selected_provider' => (string)($best->storage_provider ?? ''),
            'active_shares_count' => (int)($best->active_shares_count ?? 0),
            'premium_mode' => $premiumMode,
            'downloader_user_id' => (int)($downloaderUser?->id ?? 0),
        ]);

        return $this->download($request, $existenceService, (int)$best->id, 'game');
    }

    /**
     * Resolve a game id to a serveable record. If the requested id points to a
     * deactivated/stale record (e.g. is_active=0 or status!=active — a leftover
     * /incoming/ row), fall back to a valid active sibling with the same titleid
     * so a stale id cached in the client still downloads instead of 404-ing.
     */
    private function resolveGameForDownload(int $id): Game
    {
        $model = Game::findOrFail($id);

        $isServeable = (string) $model->status === 'active' && (int) $model->is_active === 1;
        if ($isServeable) {
            return $model;
        }

        $titleId = strtoupper(trim((string) $model->titleid));
        if ($titleId !== '') {
            $valid = Game::query()
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                ->where('status', 'active')
                ->where('is_active', 1)
                ->orderByDesc('id')
                ->first();
            if ($valid) {
                Log::info('download_resolved_stale_to_active', [
                    'requested_id' => $id,
                    'resolved_id'  => (int) $valid->id,
                    'titleid'      => $titleId,
                ]);
                return $valid;
            }
        }

        // No active sibling — serve the requested record as last resort.
        return $model;
    }

    // ---- v2 chunked install manifest (new clients only) -------------------
    // Returns { manifest_url } pointing at the chunked install.json on the CDN.
    // The new NRO fetches that to drive the DirectNCA/chunked installer; on 404
    // (or non-B2 title) it falls back to the legacy NSP path. Old clients never
    // hit these endpoints, so nothing about the legacy resolve changes.
    public function gameInstallManifest(Request $request, int $id)
    {
        return $this->installManifestResponse($id, 'game');
    }

    public function updateInstallManifest(Request $request, int $id)
    {
        return $this->installManifestResponse($id, 'update');
    }

    public function dlcInstallManifest(Request $request, int $id)
    {
        return $this->installManifestResponse($id, 'dlc');
    }

    private function installManifestResponse(int $id, string $type)
    {
        // Kill-switch do chunk v3 (config/features.php). O 404 aqui já é o
        // caminho de desligamento previsto no comentário acima: o cliente cai
        // no instalador NSP legado sozinho. Não precisa de tratamento novo no NRO.
        if (!config('features.chunk_v3_enabled')) {
            return response()->json(['manifest_url' => null], 404);
        }

        try {
            $model = match ($type) {
                'update' => \App\Models\GameUpdate::findOrFail($id),
                'dlc'    => \App\Models\GameDlc::findOrFail($id),
                default  => $this->resolveGameForDownload($id),
            };
        } catch (\Throwable) {
            return response()->json(['manifest_url' => null], 404);
        }

        // Chunked install.json only exists for B2-backed titles.
        $provider = strtolower((string) ($model->storage_provider
            ?? ($model->baseGame->storage_provider ?? '')));
        if ($provider !== 'b2') {
            return response()->json(['manifest_url' => null], 404);
        }

        // CDN layout (matches npshop:chunk-*-v3):
        //   base   -> games/<TITLEID>/base/install.json
        //   update -> games/<BASE_TID>/update/install.json
        //   dlc    -> games/<PROGRAM_ID>/dlc/install.json
        [$tid, $ct] = match ($type) {
            'update' => [strtoupper((string) $model->base_title_id), 'update'],
            'dlc'    => [strtoupper((string) $model->program_id), 'dlc'],
            default  => [strtoupper((string) $model->titleid), 'base'],
        };
        if (!preg_match('/^[0-9A-F]{16}$/', (string) $tid)) {
            return response()->json(['manifest_url' => null], 404);
        }

        $base = nps_cdn_base_url() . "/games/{$tid}/{$ct}";
        $url  = "{$base}/install.json";
        // chunk_manifest_url is the v3 chunked manifest.json consumed by the
        // sysmodule handoff path (it lists the 64MiB chunks + per-chunk SHA).
        return response()->json([
            'manifest_url'       => $url,
            'chunk_manifest_url' => "{$base}/manifest.json",
            'titleid'            => $tid,
            'content_type'       => $ct,
        ]);
    }

    // 128x128 JPEG thumbnail of a title icon, for the background-download overlay
    // (the Tesla overlay can't decode the full 1024x1024 icon in its tiny heap).
    // GD-resized and disk-cached; the source is the public CDN icon.
    public function iconThumb(string $tid)
    {
        $tid = strtoupper($tid);
        if (!preg_match('/^[0-9A-F]{16}$/', $tid)) {
            abort(404);
        }

        $cacheDir = storage_path('app/icon-thumbs');
        $cachePath = $cacheDir . '/' . $tid . '.jpg';
        $placeholder = public_path('assets/nogameimage.jpg');

        if (!is_file($cachePath)) {
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
            }

            $data = null;
            foreach ($this->iconSourceUrls($tid) as $srcUrl) {
                $data = $this->fetchImageBytes($srcUrl);
                if ($data !== null) {
                    break;
                }
            }

            if ($data === null || !$this->makeThumb($data, $cachePath)) {
                // Nunca 500/404: devolve placeholder (sem cachear, p/ retentar depois).
                if (is_file($placeholder)) {
                    return response()->file($placeholder, [
                        'Content-Type' => 'image/jpeg',
                        'Cache-Control' => 'public, max-age=3600',
                    ]);
                }
                abort(404);
            }
        }

        return response()->file($cachePath, [
            'Content-Type'  => 'image/jpeg',
            'Cache-Control' => 'public, max-age=2592000',
        ]);
    }

    /**
     * Fontes de ícone por ordem de confiabilidade: CDN próprio, eShop (via
     * eshop_nsuid), gamedata e retro metadata. eShop é a fonte mais confiável.
     *
     * @return array<int,string>
     */
    private function iconSourceUrls(string $tid): array
    {
        $urls = [nps_cdn_base_url() . "/site/images/{$tid}_icon.jpg"];
        try {
            $nsuid = DB::table('games')->whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])->value('eshop_nsuid');
            if ($nsuid && \Illuminate\Support\Facades\Schema::hasTable('eshop_titles')) {
                $eshop = DB::table('eshop_titles')->where('nsuid', $nsuid)->first();
                foreach (['icon_url', 'banner_url', 'hero_url'] as $col) {
                    if (!empty($eshop->$col ?? null)) {
                        $urls[] = (string) $eshop->$col;
                    }
                }
            }
            $gd = DB::table('gamedata')->whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])->first();
            if ($gd) {
                foreach (['cover_url', 'image'] as $col) {
                    if (!empty($gd->$col ?? null)) {
                        $urls[] = (string) $gd->$col;
                    }
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('retro_game_metadata')) {
                $rc = DB::table('retro_game_metadata')->whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])->value('cover_url');
                if ($rc) {
                    $urls[] = (string) $rc;
                }
            }
        } catch (\Throwable $e) {
            // best-effort
        }

        return array_values(array_unique(array_filter($urls, fn ($u) => is_string($u) && str_starts_with($u, 'http'))));
    }

    /**
     * Baixa bytes de imagem com guardas (timeout, content-type, tamanho).
     */
    private function fetchImageBytes(string $url): ?string
    {
        if (trim($url) === '') {
            return null;
        }
        try {
            $resp = Http::withOptions(['timeout' => 12, 'connect_timeout' => 6, 'verify' => false])->get($url);
            if (!$resp->successful()) {
                return null;
            }
            $ct = strtolower((string) $resp->header('Content-Type'));
            if ($ct !== '' && !str_contains($ct, 'image')) {
                return null; // rejeita HTML/JSON (ex.: página de erro do CDN)
            }
            $len = (int) $resp->header('Content-Length');
            if ($len > 12 * 1024 * 1024) {
                return null;
            }
            $bytes = $resp->body();
            if (strlen($bytes) < 64 || strlen($bytes) > 12 * 1024 * 1024) {
                return null;
            }
            if (@getimagesizefromstring($bytes) === false) {
                return null;
            }

            return $bytes;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Gera o thumb 128x128, com guarda contra imagens absurdas (GD OOM).
     */
    private function makeThumb(string $data, string $cachePath): bool
    {
        try {
            $info = @getimagesizefromstring($data);
            if ($info === false) {
                return false;
            }
            [$w, $h] = $info;
            if ($w < 1 || $h < 1 || ($w * $h) > 25_000_000) {
                return false;
            }
            $src = @imagecreatefromstring($data);
            if (!$src) {
                return false;
            }
            $size = 128;
            $dst = imagecreatetruecolor($size, $size);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $size, $size, imagesx($src), imagesy($src));
            $ok = imagejpeg($dst, $cachePath, 88);
            imagedestroy($src);
            imagedestroy($dst);

            return (bool) $ok;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function download(
        Request              $request,
        FileExistenceService $existenceService,
        int                  $id,
        string               $type = 'game'
    )
    {
        try {
            $model = match ($type) {
                'update' => \App\Models\GameUpdate::findOrFail($id),
                'dlc' => \App\Models\GameDlc::findOrFail($id),
                default => $this->resolveGameForDownload($id),
            };

            $provider = strtolower((string)($model->storage_provider ?? ''));

            $authError = $this->validateDeviceForAnonymousRequest($request);
            if ($authError) {
                return $authError;
            }

            // NormalizaÃ§Ã£o para o tryDownload
            $resolvedProvider = $this->resolveStorageProvider($model, $type);

            $downloadable = (object)[
                'id' => $model->id,
                'type' => $type,
                'url' => (string)$model->url,
                'filename' => $model->filename,
                'storage_provider' => $resolvedProvider,
                'user_id' => ($type === 'game') ? $model->user_id : ($model->baseGame->user_id ?? 15906),
                'requested_user_id' => ($type === 'game') ? (int)($model->user_id ?? 0) : (int)($model->baseGame->user_id ?? 0),
                'model' => $model,
            ];
            
            $downloadable->titleid = ($type === 'game') 
                ? ($model->titleid ?: ($model->baseGame->titleid ?? ''))
                : ($model->base_title_id ?: ($model->baseGame->titleid ?? ''));

            $downloadable->community_origin_request = $this->isCommunityOriginRequest($type, $model);
            $downloadable = $this->resolveSourceDownloadable($downloadable);

            $downloaderUser = $request->user();

            if (!$downloaderUser) {
                $rawDeviceId = (string)(
                    $request->input('device_id')
                    ?? $request->header('X-Device-ID')
                    ?? $request->header('device_id')
                    ?? ''
                );
                $deviceId = strtoupper(preg_replace('/[^A-F0-9]/i', '', $rawDeviceId));

                if ($deviceId !== '') {
                    $device = \App\Models\DeviceCode::where('device_id', $deviceId)
                        ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
                        ->latest('id')
                        ->first();

                    if ($device) {
                        $downloaderUser = User::find($device->user_id);
                    }
                }
            }

            $preferredPremiumProvider = $this->resolvePreferredPremiumProviderForRequest($downloaderUser, $downloadable);
            $downloadable = $this->preferPremiumDownloadable($downloadable, $type, $model, $downloaderUser, $preferredPremiumProvider);
            $premiumMode = (bool)($downloaderUser?->isPremiumLibraryActiveOnConsole() ?? false);

            $isPremiumCatalogItem = $this->isPremiumCatalogItem($downloadable);
            $canAccessPremiumCatalogItem = $this->canAccessPremiumCatalogItem($downloaderUser, $downloadable);
            if ($isPremiumCatalogItem && !$canAccessPremiumCatalogItem) {
                Log::warning('Premium source requested by non-premium user; trying community mirror fallback.', [
                    'download_id' => (int)($downloadable->id ?? 0),
                    'type' => (string)($downloadable->type ?? ''),
                    'provider' => (string)($downloadable->storage_provider ?? ''),
                    'downloader_user_id' => (int)($downloaderUser?->id ?? 0),
                    'owner_user_id' => (int)($downloadable->user_id ?? 0),
                ]);
            }

            $this->ensurePremiumUsesPrimaryProviders($downloadable, $isPremiumCatalogItem);

            // ==========================
            // HEAD (resposta rÃ¡pida)
            // ==========================
            if ($request->isMethod('HEAD')) {
                return $this->headDownloadResponse($request, $downloadable);
            }

            // ==========================
            // Fluxo principal (provider atual)
            // ==========================
            try {
                if (!$isPremiumCatalogItem || $canAccessPremiumCatalogItem) {
                    // Premium mode blocked non-premium source restriction removed

                    // Sonda de seguranÃ§a antes de tentar o download
                    $mainProbeOk = $this->isSourceAccessibleProbe($downloadable->storage_provider, $downloadable->url, $downloadable->model);
                    if (!$mainProbeOk) {
                        throw new \RuntimeException("Primary source probe failed for provider: {$downloadable->storage_provider}");
                    }

                    $response = $this->tryDownload($request, $downloadable, $existenceService);

                    if ($response) {
                        $this->forgetUnavailableContent($type, $id);
                        return $response;
                    }
                }
            } catch (Throwable $e) {
                Log::warning("Primary download failed for {$type} {$id} (User {$downloadable->user_id}). Error: " . $e->getMessage());

                if ($this->isCorruptRemoteFileError($e)) {
                    return $this->downloadError($request, 409, 'corrupt_remote_file');
                }

                $status = $this->classifyFailureStatus($e);
                if ($status && $this->shouldPersistFailureStatus($e, $status)) {
                    $this->markError($downloadable, $status);
                    if ($status === 'missing') {
                        $this->rememberUnavailableContent($type, $id);
                    }
                } elseif ($status) {
                    Log::info('Skipping persistent content status update for transient download failure.', [
                        'download_id' => (int)($downloadable->id ?? 0),
                        'type' => (string)($downloadable->type ?? ''),
                        'status' => $status,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // ==========================
            // Fallback: mirrors
            // ==========================
            $targetTitleId = (string)($downloadable->titleid ?? '');
            if ($targetTitleId !== '') {
                Log::info("[FALLBACK] Starting mirror search for TitleID: {$targetTitleId}", [
                    'source_id' => $id,
                    'type' => $type
                ]);

                // Em modo premium: somente mirrors premium.
                // Fora do modo premium: premium primeiro, depois community.
                $enabledPremiumProviders = StorageProviderCatalog::premium();
                $fallbackProviderSets = [$enabledPremiumProviders, GameMirrorService::COMMUNITY_PROVIDERS];

                foreach ($fallbackProviderSets as $providers) {
                    $mirrors = $this->mirrorService->activeMirrorsByTitleId(
                        (string)$downloadable->titleid,
                        $type === 'game' ? (int)$model->id : null,
                        10, // Aumentado o limite para encontrar mais candidatos
                        $providers
                    );


                    foreach ($mirrors as $share) {
                        $mirrorModel = $this->resolveMirrorModel($share, $type, $model);

                        if (!$mirrorModel || $mirrorModel->id === $model->id) {
                            continue;
                        }

                        // Sonda de acessibilidade para evitar fallback para links quebrados
                        $mirrorProvider = strtolower(trim((string)($mirrorModel->storage_provider ?: $share->game->storage_provider ?: 'google')));
                        $mirrorFileId = (string)($mirrorModel->url ?: $mirrorModel->drive_file_id);
                        
                        if (!$this->isSourceAccessibleProbe($mirrorProvider, $mirrorFileId, $mirrorModel)) {
                            continue;
                        }

                        try {
                            Log::info('Trying mirror fallback candidate.', [
                                'titleid' => (string)$downloadable->titleid,
                                'type' => $type,
                                'source_download_id' => (int)($downloadable->id ?? 0),
                                'source_provider' => (string)($downloadable->storage_provider ?? ''),
                                'candidate_download_id' => (int)($mirrorModel->id ?? 0),
                                'candidate_provider' => (string)($mirrorModel->storage_provider ?? ''),
                            ]);

                            $mirrorDownloadable = $this->buildMirrorDownloadable($mirrorModel, $type, (string)$downloadable->titleid);

                            // Também aplica Range-safe bypass para mirror premium e sniff pequeno
                            $rangeHeader = trim((string)$request->header('Range', ''));
                            if ($rangeHeader !== '' && preg_match('/bytes=(\d+)-(\d*)/i', $rangeHeader, $m)) {
                                $start = (int)$m[1];
                                $end = ($m[2] === '') ? ($start + 65535) : (int)$m[2];
                                $maxEndAllowed = max(1024, $this->tinyB2RangeProxyMaxBytes() - 1);

                                if ($start >= 0 && $end >= $start && $end <= $maxEndAllowed) {
                                    try {
                                        $ownerUser = $this->resolveOwnerUser($mirrorDownloadable);
                                        $provider = $this->getProviderForGame($mirrorDownloadable);
                                        if ($provider instanceof B2StorageProvider) {
                                            $publicUrl = $provider->createPublicLink($ownerUser, (string)$mirrorDownloadable->url);
                                            if ($publicUrl) {
                                                Log::info('Range-safe bypass (mirror sniff) granted.', [
                                                    'download_id' => (int)$mirrorDownloadable->id,
                                                    'type' => (string)$mirrorDownloadable->type,
                                                    'range' => $rangeHeader,
                                                    'start' => $start,
                                                    'end' => $end,
                                                    'user_agent' => substr((string)$request->userAgent(), 0, 180),
                                                ]);
                                                return response('', 302, [
                                                    'Location' => $publicUrl,
                                                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                                                    'Pragma' => 'no-cache',
                                                ]);
                                            }
                                        }
                                    } catch (Throwable $e) {
                                        Log::warning('Range-safe bypass (mirror) failed; continuing.', [
                                            'download_id' => (int)$mirrorDownloadable->id,
                                            'type' => (string)$mirrorDownloadable->type,
                                            'error' => $e->getMessage(),
                                        ]);
                                    }
                                }
                            }
                            $response = $this->tryDownload($request, $mirrorDownloadable, $existenceService);
                            if ($response) {
                                Log::info('Mirror fallback succeeded.', [
                                    'titleid' => (string)$downloadable->titleid,
                                    'type' => $type,
                                    'source_download_id' => (int)($downloadable->id ?? 0),
                                    'source_provider' => (string)($downloadable->storage_provider ?? ''),
                                    'resolved_download_id' => (int)($mirrorModel->id ?? 0),
                                    'resolved_provider' => (string)($mirrorModel->storage_provider ?? ''),
                                ]);
                                $this->forgetUnavailableContent($type, $id);
                                return $response;
                            }
                        } catch (Throwable $e) {
                            Log::warning('Community mirror download attempt failed.', [
                                'titleid' => (string)$downloadable->titleid,
                                'type' => $type,
                                'mirror_game_id' => (int)($mirrorModel->id ?? 0),
                                'mirror_provider' => (string)($mirrorModel->storage_provider ?? ''),
                                'error' => $e->getMessage(),
                            ]);
                            $mirrorStatus = $this->classifyFailureStatus($e);
                            if ($mirrorStatus && $mirrorDownloadable && $this->shouldPersistFailureStatus($e, $mirrorStatus)) {
                                $this->markError($mirrorDownloadable, $mirrorStatus);
                            }
                        }
                    }
                }
            }

            if ($isPremiumCatalogItem && !$canAccessPremiumCatalogItem) {
                return $this->downloadError($request, 403, 'premium_required');
            }

            if ($isPremiumCatalogItem) {
                return $this->downloadError($request, 404, 'file_unavailable');
            }

            return $this->downloadError($request, 404, 'file_unavailable');
        } catch (ModelNotFoundException) {
            $this->rememberUnavailableContent($type, $id);
            return $this->downloadError($request, 404, 'file_not_found');
        } catch (HttpExceptionInterface $e) {
            if ((int)$e->getStatusCode() === 404) {
                $this->rememberUnavailableContent($type, $id);
            }
            return $this->downloadError($request, $e->getStatusCode(), $e->getMessage() ?: 'download_error');
        } catch (Throwable $e) {
            Log::error('Download endpoint failed unexpectedly.', [
                'download_id' => $id,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);
            return $this->downloadError($request, 500, 'download_internal_error');
        }
    }

    private function isPremiumCatalogItem($downloadable): bool
    {
        $provider = strtolower((string)($downloadable->storage_provider ?? ''));
        return in_array($provider, StorageProviderCatalog::premium(), true);
    }

    private function ensurePremiumUsesPrimaryProviders($downloadable, bool $isPremiumCatalogItem): void
    {
        if (!$isPremiumCatalogItem) {
            return;
        }

        $provider = strtolower((string)($downloadable->storage_provider ?? ''));

        if (!in_array($provider, StorageProviderCatalog::premium(), true)) {
            Log::warning('Premium download attempted on non-premium provider.', [
                'download_id' => $downloadable->id,
                'storage_provider' => $downloadable->storage_provider,
            ]);
            abort(404, 'Arquivo premium somente disponÃ­vel via providers premium.');
        }
    }

    private function canAccessPremiumCatalogItem(?User $downloaderUser, object $downloadable): bool
    {
        $downloadTitleId = nps_normalize_titleid((string)($downloadable->titleid ?? ''));
        if ($downloadTitleId !== null && in_array($downloadTitleId, self::PUBLIC_PREMIUM_TITLE_IDS, true)) {
            return true;
        }

        return $downloaderUser instanceof User && (int) $downloaderUser->id > 0;
    }

    private function tryDownload(
        Request              $request,
                             $downloadable,
        FileExistenceService $existenceService
    )
    {
        $providerName = strtolower((string)($downloadable->storage_provider ?? ''));
        $provider = $this->getProviderForGame($downloadable);
        $ownerUser = $this->resolveOwnerUser($downloadable);
        $fileId = (string)($downloadable->url ?? '');

        if (!$ownerUser || $fileId === '') {
            abort(404, 'Arquivo indisponivel.');
        }

        if ($providerName === 'b2' && $provider instanceof B2StorageProvider) {
            $knownSize = max(0, (int)($downloadable->fileSize ?? $downloadable->size_bytes ?? 0));
            $b2SignedTtl = $this->resolvePremiumSignedUrlTtlSeconds($knownSize, 'b2');
            $signedSource = $this->resolvePremiumSignedLinkSource();
            if ($signedSource === 'b2') {
                $signedUrl = trim((string) $provider->temporaryOriginUrl($fileId, $b2SignedTtl));
            } else {
                $signedUrl = trim((string) $provider->generateCdnUrl($fileId, $b2SignedTtl));
            }
            Log::debug('FINAL_DOWNLOAD_URL', [
                'flow' => 'proxy_download_b2',
                'provider' => 'b2',
                'signed_source' => $signedSource,
                'download_id' => (int)($downloadable->id ?? 0),
                'type' => (string)($downloadable->type ?? ''),
                'file_id' => $fileId,
                'url' => $signedUrl,
            ]);

            return response('', 302)
                ->header('Location', $signedUrl)
                ->header('Content-Length', '0')
                ->header('Cache-Control', 'no-store')
                ->header('Pragma', 'no-cache')
                ->header('Accept-Ranges', 'bytes');
        }

        if (in_array($providerName, ['google', 'onedrive'], true)) {
            $directUrl = $this->resolveValidatedCloudDirectUrl(
                $provider,
                $ownerUser,
                $fileId,
                $downloadable
            );

            if ($directUrl && filter_var($directUrl, FILTER_VALIDATE_URL) !== false) {
                Log::info('Cloud direct download granted.', [
                    'download_id' => (int)($downloadable->id ?? 0),
                    'type' => (string)($downloadable->type ?? ''),
                    'provider' => $providerName,
                    'owner_user_id' => (int)($ownerUser->id ?? 0),
                ]);

                return response('', 302)
                    ->header('Location', $directUrl)
                    ->header('Content-Length', '0')
                    ->header('Cache-Control', 'no-store')
                    ->header('Pragma', 'no-cache')
                    ->header('Accept-Ranges', 'bytes');
            }
        }

        return $provider->streamFile($ownerUser, $request, $fileId, null);
    }

    private function resolvePremiumSignedUrlTtlSeconds(int $fileSizeBytes, string $provider): int
    {
        $provider = strtolower(trim($provider));
        $defaultTtl = match ($provider) {
            'b2' => 86400,    // 24h
            default => 86400, // 24h
        };

        $configuredTtl = (int)config("services.{$provider}.download_ttl_seconds", $defaultTtl);
        $ttl = max(3600, min(86400, $configuredTtl));

        return $ttl;
    }

    private function resolvePremiumSignedLinkSource(): string
    {
        return 'b2';
    }

    private function isB2SignedUrlReusable(string $signedUrl): bool
    {
        $remaining = $this->b2SignedUrlRemainingSeconds($signedUrl);
        if ($remaining === null) {
            return false;
        }

        return $remaining >= 120;
    }

    private function b2SignedUrlRemainingSeconds(string $signedUrl): ?int
    {
        $query = parse_url($signedUrl, PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            return null;
        }

        parse_str($query, $params);
        $dateRaw = trim((string)($params['X-Amz-Date'] ?? ''));
        $expiresRaw = (int)($params['X-Amz-Expires'] ?? 0);

        if ($dateRaw === '' || $expiresRaw <= 0) {
            return null;
        }

        $issuedAt = \DateTimeImmutable::createFromFormat('Ymd\THis\Z', $dateRaw, new \DateTimeZone('UTC'));
        if (!$issuedAt instanceof \DateTimeImmutable) {
            return null;
        }

        $deadline = $issuedAt->modify('+' . $expiresRaw . ' seconds');
        if (!$deadline instanceof \DateTimeImmutable) {
            return null;
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return $deadline->getTimestamp() - $now->getTimestamp();
    }

    private function isB2SignedUrlUsable(string $signedUrl): bool
    {
        $signedUrl = trim($signedUrl);
        if ($signedUrl === '') {
            return false;
        }

        $cacheKey = 'b2-signed-usable:' . sha1($signedUrl);
        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return (bool)$cached;
        }

        try {
            $probe = Http::withOptions([
                'allow_redirects' => ['max' => 2, 'strict' => false, 'referer' => false],
                'http_errors' => false,
                'timeout' => 10,
                'connect_timeout' => 5,
                'verify' => false,
            ])->withHeaders([
                'Range' => 'bytes=0-63',
                'Accept' => '*/*',
                'User-Agent' => self::B2_USER_AGENT,
            ])->get($signedUrl);

            $status = (int)$probe->status();
            $contentType = strtolower(trim((string)$probe->header('Content-Type', '')));
            $usable = $status === 200 || $status === 206;

            if ($usable && (
                str_contains($contentType, 'text/html')
                || str_contains($contentType, 'application/json')
            )) {
                $usable = false;
            }

            if ($usable) {
                $sample = (string)$probe->body();
                $prefix = strtolower(trim(substr($sample, 0, 80)));
                if (
                    $prefix === ''
                    || str_starts_with($prefix, '<!doctype')
                    || str_starts_with($prefix, '<html')
                    || str_starts_with($prefix, '{"')
                    || str_starts_with($prefix, '{"error')
                    || str_starts_with($prefix, '{"message')
                ) {
                    $usable = false;
                }
            }

            Cache::put($cacheKey, $usable, now()->addSeconds($usable ? 180 : 30));

            if (!$usable) {
                Log::warning('[B2] signed URL probe returned unexpected status.', [
                    'status' => $status,
                    'url' => $signedUrl,
                ]);
            }

            return $usable;
        } catch (Throwable $e) {
            Log::warning('[B2] signed URL probe failed with exception.', [
                'error' => $e->getMessage(),
            ]);
            Cache::put($cacheKey, false, now()->addSeconds(30));
            return false;
        }
    }

    private function classifyFailureStatus(Throwable $e): string
    {
        $msg = strtolower($e->getMessage());

        if (str_contains($msg, '403') || str_contains($msg, 'forbidden') || str_contains($msg, 'unauthorized') || str_contains($msg, '401')) {
            return 'no_access';
        }
        if (str_contains($msg, '404') || str_contains($msg, 'not found') || str_contains($msg, 'file missing')) {
            return 'missing';
        }

        return 'error';
    }

    private function shouldPersistFailureStatus(Throwable $e, string $status): bool
    {
        if (!in_array($status, ['missing', 'no_access'], true)) {
            return false;
        }

        $msg = strtolower(trim($e->getMessage()));

        if ($msg === '') {
            return $status === 'missing';
        }

        $transientMarkers = [
            'primary source probe failed',
            'sqlstate[hy000] [2002]',
            'connection refused',
            'timed out',
            'timeout',
            'could not resolve host',
            'temporarily unavailable',
            'service unavailable',
            'too many requests',
            'arquivo nao encontrado na api mm',
        ];

        foreach ($transientMarkers as $marker) {
            if (str_contains($msg, $marker)) {
                return false;
            }
        }

        return true;
    }

    private function markError($downloadable, string $status)
    {
        $title = (string)($downloadable->model->title ?? $downloadable->filename ?? '');
        Log::error("[DownloadError] Marking {$downloadable->type} #{$downloadable->id} as {$status}. Title: {$title}");

        // Atualiza APENAS o registro especÃ­fico que falhou.
        // NÃ£o usamos markFamilyStatus para evitar que um mirror ruim derrube o jogo globalmente.
        if ($downloadable->model instanceof \Illuminate\Database\Eloquent\Model) {
            try {
                $downloadable->model->status = $status;
                $downloadable->model->save();
            } catch (\Throwable $e) {
                Log::error("Failed to update status for model: " . $e->getMessage());
            }
        }
    }

    private function getProviderForGame($downloadable): FileProviderInterface
    {
        $provider = strtolower(trim((string)($downloadable->storage_provider ?? '')));
        $provider = match ($provider) {
            'backblaze', 'backblazeb2', 'backblaze_b2' => 'b2',
            default => $provider,
        };

        return match ($provider) {
            'onedrive' => app(\App\Services\Storage\OneDriveProvider::class),
            'b2' => app(\App\Services\Storage\B2StorageProvider::class),
            'google', '' => app(GoogleDriveProvider::class),

            default => abort(400, "Unknown storage provider: {$provider}"),
        };
    }

    private function resolveCanonicalBaseGame(?Game $game): ?Game
    {
        if (!$game) {
            return null;
        }

        if ((string)($game->status ?? '') !== 'active') {
            return null;
        }

        return $game;
    }

    private function resolveSourceDownloadable(object $downloadable): object
    {
        $sourceModel = $downloadable->model;
        $sourceUserId = (int)$downloadable->user_id;
        $sourceProvider = (string)$downloadable->storage_provider;
        $sourceUrl = (string)($downloadable->url ?? '');
        $sourceFilename = (string)($downloadable->filename ?? '');

        if ($downloadable->type === 'game') {
            $currentProvider = strtolower(trim((string)$sourceProvider));
            if ($currentProvider === 'b2' && $this->shouldResolveMissingB2Path($sourceUrl)) {
                $resolvedB2Path = $this->resolveMissingB2PathForTitleId((string)($downloadable->titleid ?? ''));
                if ($resolvedB2Path !== null) {
                    $sourceUrl = $resolvedB2Path;
                    if (trim($sourceFilename) === '') {
                        $sourceFilename = basename($resolvedB2Path);
                    }
                }
            }
            $hasPremiumSource = in_array($currentProvider, StorageProviderCatalog::premium(), true)
                && trim($sourceUrl) !== '';

            if ($hasPremiumSource) {
                $downloadable->source_model = $sourceModel;
                $downloadable->model = $sourceModel;
                $downloadable->user_id = $sourceUserId;
                $downloadable->storage_provider = $this->normalizeProviderFromFileIdentifier($sourceProvider, $sourceUrl);
                $downloadable->url = $sourceUrl;
                $downloadable->filename = $sourceFilename;

                return $downloadable;
            }

            $rootGame = $this->resolveCanonicalBaseGame($downloadable->model);
            if ($rootGame) {
                $sourceModel = $rootGame;
                $sourceUserId = (int)$rootGame->user_id;
                $sourceProvider = (string)($rootGame->storage_provider ?: $sourceProvider);
                $sourceUrl = (string)($rootGame->url ?: $sourceUrl);
                $sourceFilename = (string)($rootGame->filename ?: $sourceFilename);
            }
        }

        if ($downloadable->type === 'update') {
            $baseGame = $downloadable->model->game;
            $rootGame = $baseGame ? $this->resolveCanonicalBaseGame($baseGame) : null;
            if ($rootGame) {
                $rootUpdate = $this->resolveRelatedMirrorContent(
                    $rootGame,
                    'update',
                    $downloadable->model,
                    $sourceProvider
                );

                if ($rootUpdate) {
                    $sourceModel = $rootUpdate;
                    $sourceUserId = (int)$rootGame->user_id;
                    $sourceProvider = (string)($rootUpdate->storage_provider ?: $rootGame->storage_provider ?: $sourceProvider);
                    $sourceUrl = (string)($rootUpdate->url ?: $sourceUrl);
                    $sourceFilename = (string)($rootUpdate->filename ?: $sourceFilename);
                    $sourceOriginalId = $rootGame->id;
                }
            }
        }

        if ($downloadable->type === 'dlc') {
            $baseGame = $downloadable->model->game;
            $rootGame = $baseGame ? $this->resolveCanonicalBaseGame($baseGame) : null;
            if ($rootGame) {
                $rootDlc = $this->resolveRelatedMirrorContent(
                    $rootGame,
                    'dlc',
                    $downloadable->model,
                    $sourceProvider
                );
                if ($rootDlc) {
                    $sourceModel = $rootDlc;
                    $sourceUserId = (int)$rootGame->user_id;
                    $sourceProvider = (string)($rootDlc->storage_provider ?: $rootGame->storage_provider ?: $sourceProvider);
                    $sourceUrl = (string)($rootDlc->url ?: $sourceUrl);
                    $sourceFilename = (string)($rootDlc->filename ?: $sourceFilename);
                    $sourceOriginalId = $rootGame->id;
                }
            }
        }

        $downloadable->source_model = $sourceModel;
        $downloadable->model = $sourceModel;
        $downloadable->user_id = $sourceUserId;
        $downloadable->storage_provider = $this->normalizeProviderFromFileIdentifier($sourceProvider, $sourceUrl);
        $downloadable->url = $sourceUrl;
        $downloadable->filename = $sourceFilename;

        return $downloadable;
    }

    private function isCommunityOriginRequest(string $type, $model): bool
    {
        $requestedBaseGame = match ($type) {
            'game' => $model instanceof Game ? $model : null,
            'update', 'dlc' => $model?->game instanceof Game ? $model->game : null,
            default => null,
        };

        if (!$requestedBaseGame) {
            return false;
        }

        $canonicalBase = $this->resolveCanonicalBaseGame($requestedBaseGame) ?: $requestedBaseGame;
        $provider = strtolower(trim((string)($canonicalBase->storage_provider ?? '')));

        if (!in_array($provider, self::COMMUNITY_PROVIDERS, true)) {
            return false;
        }

        // game_shares deixou de ser requisito: um jogo comunitário publicado
        // (visível = status active + is_active) é baixável, mesmo sem share row
        // (jogos via pipeline/contrib não criam share).
        return strtolower(trim((string) ($canonicalBase->status ?? ''))) === 'active'
            && (int) ($canonicalBase->is_active ?? 0) === 1;
    }

    private function resolveDownloaderUserFromRequest(Request $request): ?User
    {
        $downloaderUser = $request->user();
        if ($downloaderUser instanceof User) {
            return $downloaderUser;
        }

        $rawDeviceId = (string)(
            $request->input('device_id')
            ?? $request->header('X-Device-ID')
            ?? $request->header('device_id')
            ?? ''
        );
        $deviceId = strtoupper(preg_replace('/[^A-F0-9]/i', '', $rawDeviceId));
        if ($deviceId === '') {
            return null;
        }

        $device = DeviceCode::query()
            ->where('device_id', $deviceId)
            ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
            ->latest('id')
            ->first();

        if (!$device) {
            return null;
        }

        return User::find((int)$device->user_id);
    }

    /**
     * @return array<string,int>
     */
    private function providerPriorityMapForTitleIdRouting(bool $premiumMode): array
    {
        $priority = [];
        $rank = 0;

        $appendProviders = function (array $providers) use (&$priority, &$rank): void {
            foreach ($providers as $provider) {
                $normalized = StorageProviderCatalog::normalize((string)$provider);
                if ($normalized === '' || array_key_exists($normalized, $priority)) {
                    continue;
                }
                $priority[$normalized] = $rank++;
            }
        };

        if ($premiumMode) {
            $appendProviders(StorageProviderCatalog::premium());
            $appendProviders(StorageProviderCatalog::community());
        } else {
            $appendProviders(StorageProviderCatalog::community());
            $appendProviders(StorageProviderCatalog::premium());
        }

        return $priority;
    }

    private function preferPremiumDownloadable(
        object $downloadable,
        string $type,
        $model,
        ?User $downloaderUser = null,
        string $preferredPremiumProvider = 'b2'
    ): object
    {
        if (empty($downloadable->titleid)) {
            return $downloadable;
        }

        $preferredPremiumProvider = StorageProviderCatalog::normalize($preferredPremiumProvider);
        if (!in_array($preferredPremiumProvider, StorageProviderCatalog::premium(), true)) {
            $preferredPremiumProvider = 'b2';
        }

        $resolvedCurrent = $this->resolveSourceDownloadable($downloadable);
        $currentProvider = strtolower(trim((string)($resolvedCurrent->storage_provider ?? '')));
        $currentUrl = trim((string)($resolvedCurrent->url ?? ''));
        if ($currentProvider === $preferredPremiumProvider && $currentUrl !== '') {
            return $resolvedCurrent;
        }

        $excludeGameId = $type === 'game'
            ? (int)($model->id ?? 0)
            : (int)($model->game->id ?? 0);

        $mirrors = $this->mirrorService->activeMirrorsByTitleId(
            (string)$downloadable->titleid,
            $excludeGameId > 0 ? $excludeGameId : null,
            5,
            StorageProviderCatalog::premium(),
            ['game']
        );

        $priorityByProvider = [
            $preferredPremiumProvider => 0,
        ];

        $mirrors = collect($mirrors)
            ->sortBy(function ($share) use ($priorityByProvider) {
                $provider = strtolower(trim((string)($share->game->storage_provider ?? '')));
                return $priorityByProvider[$provider] ?? 5;
            })
            ->values();

        foreach ($mirrors as $share) {
            $mirrorModel = $this->resolveMirrorModel($share, $type, $model);
            if (!$mirrorModel) {
                continue;
            }

            $preferred = $this->resolveSourceDownloadable(
                $this->buildMirrorDownloadable($mirrorModel, $type, (string)$downloadable->titleid)
            );
            if (trim((string)($preferred->url ?? '')) === '') {
                continue;
            }
            $preferredProvider = strtolower(trim((string)($preferred->storage_provider ?? '')));
            if ($preferredProvider !== $preferredPremiumProvider) {
                continue;
            }
            $preferred->community_origin_request = (bool)($downloadable->community_origin_request ?? false);
            $preferred->requested_user_id = (int)($downloadable->requested_user_id ?? 0);
            $preferred->force_premium_mirror = true;

            return $preferred;
        }

        foreach ($mirrors as $share) {
            $mirrorModel = $this->resolveMirrorModel($share, $type, $model);
            if (!$mirrorModel) {
                continue;
            }

            $fallback = $this->resolveSourceDownloadable(
                $this->buildMirrorDownloadable($mirrorModel, $type, (string)$downloadable->titleid)
            );
            if (trim((string)($fallback->url ?? '')) === '') {
                continue;
            }
            $fallback->community_origin_request = (bool)($downloadable->community_origin_request ?? false);
            $fallback->requested_user_id = (int)($downloadable->requested_user_id ?? 0);
            $fallback->force_premium_mirror = true;

            return $fallback;
        }

        return $resolvedCurrent;
    }

    private function resolvePreferredPremiumProviderForDownload(): string
    {
        $enabledPremium = StorageProviderCatalog::premium();

        return (string) ($enabledPremium[0] ?? 'b2');
    }

    private function resolvePreferredPremiumProviderForRequest(?User $downloaderUser, object $downloadable): string
    {
        if (!$downloaderUser instanceof User) {
            return 'b2';
        }

        if (!$downloaderUser->isPremiumLibraryActiveOnConsole()) {
            return 'b2';
        }

        return 'b2';
    }

    private function premiumHasQuotaForDownload(User $user, object $downloadable): bool
    {
        $window = $this->resolveUsageWindowForUser((int)$user->id);
        $remaining = $window
            ? (int)$this->bandwidthQuotaService->totalRemainingQuota((int)$user->id, $window)
            : (int)$this->bandwidthQuotaService->activeCreditBytes((int)$user->id);

        if ($remaining <= 0) {
            return false;
        }

        $knownSize = $this->resolveKnownFileSize($downloadable);
        if ($knownSize <= 0) {
            return true;
        }

        $requiredQuotaBytes = (int)$this->bandwidthQuotaService->quotaDebitForDownloadedBytes($knownSize);
        if ($requiredQuotaBytes <= 0) {
            return true;
        }

        return $remaining >= $requiredQuotaBytes;
    }

    private function resolveUsageWindowForUser(int $userId): ?UsageWindow
    {
        if ($userId <= 0) {
            return null;
        }

        return UsageWindow::query()
            ->where('user_id', $userId)
            ->where('window_key', now()->format('Y-m'))
            ->first();
    }

    private function resolveMissingB2PathForTitleId(string $titleId): ?string
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if ($normalizedTitleId === null) {
            return null;
        }

        $cacheKey = 'hb:b2:path-by-titleid:' . $normalizedTitleId;
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        /** @var B2StorageProvider $b2 */
        $b2 = app(B2StorageProvider::class);
        $prefixes = [
            "games/{$normalizedTitleId}/base",
            "games/{$normalizedTitleId}",
        ];

        $candidates = [];
        foreach ($prefixes as $prefix) {
            try {
                $listed = $b2->listFilesRecursive($prefix);
                foreach ($listed as $row) {
                    $path = trim((string)($row['FullPath'] ?? ''));
                    if ($path !== '') {
                        $candidates[] = $path;
                    }
                }
            } catch (Throwable $e) {
                Log::warning('B2 title path listing failed', [
                    'titleid' => $normalizedTitleId,
                    'prefix' => $prefix,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $resolved = $this->pickPreferredB2BasePathFromCandidates($normalizedTitleId, $candidates);
        if ($resolved !== null) {
            Cache::put($cacheKey, $resolved, now()->addMinutes(15));
        }

        return $resolved;
    }

    /**
     * @param array<int,string> $candidates
     */
    private function pickPreferredB2BasePathFromCandidates(string $titleId, array $candidates): ?string
    {
        $bestPath = null;
        $bestScore = -1;

        foreach ($candidates as $candidate) {
            $normalized = trim(str_replace('\\', '/', (string)$candidate), '/');
            if ($normalized === '') {
                continue;
            }

            $score = $this->scoreB2GamePathCandidate($normalized, $titleId);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestPath = $normalized;
            }
        }

        return $bestScore >= 0 ? $bestPath : null;
    }

    private function scoreB2GamePathCandidate(string $path, string $titleId): int
    {
        $lower = strtolower($path);
        $score = -1000;

        if (!preg_match('/\.(nsp|nsz|xci|ncz)$/i', $path)) {
            return $score;
        }

        $score = 0;
        if (str_contains($lower, '/games/')) {
            $score += 10;
        }
        if (str_contains($lower, '/' . strtolower($titleId) . '/')) {
            $score += 30;
        }
        if (str_contains($lower, '/base/')) {
            $score += 100;
        }
        if (str_contains($lower, '/updates/') || str_contains($lower, '/update/')) {
            $score -= 80;
        }
        if (str_contains($lower, '/dlc/')) {
            $score -= 80;
        }
        if (str_contains($lower, '[v0]')) {
            $score += 20;
        }
        if (str_ends_with($lower, '.nsz')) {
            $score += 8;
        } elseif (str_ends_with($lower, '.nsp')) {
            $score += 6;
        } elseif (str_ends_with($lower, '.xci')) {
            $score += 4;
        } elseif (str_ends_with($lower, '.ncz')) {
            $score += 2;
        }

        return $score;
    }

    private function shouldResolveMissingB2Path(string $sourceUrl): bool
    {
        $url = trim((string)$sourceUrl);
        if ($url === '') {
            return true;
        }

        $decoded = strtolower(rawurldecode($url));
        if (str_contains($decoded, '/magic-monkei/')) {
            return true;
        }

        return false;
    }

    private function resolveMirrorModel($share, string $type, $model)
    {
        $mirrorBase = $share->game;
        if (!$mirrorBase || (string)$mirrorBase->status !== 'active') {
            return null;
        }

        return $this->resolveRelatedMirrorContent($mirrorBase, $type, $model);
    }

    private function pickPreferredMirrorContent(iterable $candidates, string $preferredProvider)
    {
        $preferredProvider = strtolower(trim($preferredProvider));

        $items = collect($candidates)
            ->filter(fn($candidate) => !empty($candidate?->url))
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        if ($preferredProvider !== '') {
            $exact = $items->first(
                fn($candidate) => strtolower(trim((string)($candidate->storage_provider ?? ''))) === $preferredProvider
            );
            if ($exact) {
                return $exact;
            }
        }

        if (in_array($preferredProvider, StorageProviderCatalog::premium(), true)) {
            $premium = $items->first(
                fn($candidate) => in_array(
                    strtolower(trim((string)($candidate->storage_provider ?? ''))),
                    StorageProviderCatalog::premium(),
                    true
                )
            );
            if ($premium) {
                return $premium;
            }
        }

        return $items->first();
    }

    private function resolveRelatedMirrorContent(Game $baseGame, string $type, $model, ?string $preferredProvider = null)
    {
        $preferredProvider = (string)($preferredProvider ?: $baseGame->storage_provider ?? '');

        return match ($type) {
            'game' => $baseGame,
            'update' => $this->resolveUpdateMirrorContent($baseGame, $model, $preferredProvider),
            'dlc' => $this->pickPreferredMirrorContent(
                $baseGame->dlcs()
                    ->where('program_id', (string)($model->program_id ?? ''))
                    ->get(),
                $preferredProvider
            ),
            default => null,
        };
    }

    private function resolveUpdateMirrorContent(Game $baseGame, $model, string $preferredProvider)
    {
        $targetVersionInt = (int)($model->version_int ?? 0);
        $targetVersion = (string)($model->version ?? '');
        $targetProgramId = (string)($model->program_id ?? '');

        $versionCandidates = $baseGame->updates()
            ->where('version_int', $targetVersionInt)
            ->get();

        // When a legacy torrent row and a v3 row coexist, prefer the canonical
        // v3 manifest path. Otherwise a stale /<program_id>/update/*.nsp URL
        // can win and leave the client resolving an artifact that no longer
        // exists, even though install.json is healthy under the base title ID.
        $canonicalBase = strtoupper(trim((string) $baseGame->titleid));
        $canonicalV3 = $versionCandidates->filter(function ($candidate) use ($canonicalBase) {
            $url = strtolower(trim((string) ($candidate->url ?? '')));
            return $canonicalBase !== ''
                && str_contains($url, 'games/' . strtolower($canonicalBase) . '/update/manifest.json');
        });
        $exactByVersionInt = $this->pickPreferredMirrorContent(
            $canonicalV3->isNotEmpty() ? $canonicalV3 : $versionCandidates,
            $preferredProvider
        );
        if ($exactByVersionInt) {
            return $exactByVersionInt;
        }

        $exactByVersion = $this->pickPreferredMirrorContent(
            $baseGame->updates()
                ->where('version', $targetVersion)
                ->get(),
            $preferredProvider
        );
        if ($exactByVersion) {
            return $exactByVersion;
        }

        // Se o update solicitado estiver quebrado/ausente em todos os mirrors,
        // usa o melhor update disponÃ­vel para o mesmo program_id como fallback.
        if ($targetProgramId !== '') {
            $compatibleByProgram = $this->pickPreferredMirrorContent(
                $baseGame->updates()
                    ->where('program_id', $targetProgramId)
                    ->orderByDesc('version_int')
                    ->get(),
                $preferredProvider
            );
            if ($compatibleByProgram) {
                return $compatibleByProgram;
            }
        }

        return null;
    }

    private function buildMirrorDownloadable($mirrorModel, string $type, string $titleId): object
    {
        $resolvedUrl = (string)($mirrorModel->url ?? '');
        $resolvedFilename = (string)($mirrorModel->filename ?? '');
        $resolvedUserId = $type === 'game'
            ? (int)($mirrorModel->user_id ?? 0)
            : (int)($mirrorModel->baseGame->user_id ?? 15906);

        return (object)[
            'id' => $mirrorModel->id,
            'type' => $type,
            'url' => $resolvedUrl,
            'filename' => $resolvedFilename,
            'storage_provider' => $this->resolveStorageProvider($mirrorModel, $type),
            'user_id' => $resolvedUserId,
            'requested_user_id' => $resolvedUserId,
            'titleid' => $titleId,
            'model' => $mirrorModel,
        ];
    }

    private function resolveStorageProvider($model, string $type): string
    {
        $provider = strtolower(trim((string)($model->storage_provider ?? '')));
        if ($provider !== '') {
            $url = (string)($model->url ?? '');
            return $this->normalizeProviderFromFileIdentifier($provider, $url);
        }

        if ($type !== 'game') {
            $baseProvider = strtolower(trim((string)($model->baseGame->storage_provider ?? '')));
            if ($baseProvider !== '') {
                $url = (string)($model->url ?? '');
                return $this->normalizeProviderFromFileIdentifier($baseProvider, $url);
            }
        }

        return 'google';
    }

    private function normalizeProviderFromFileIdentifier(string $provider, string $fileIdentifier): string
    {
        $normalizedProvider = strtolower(trim($provider));
        $normalizedProvider = match ($normalizedProvider) {
            'backblaze', 'backblazeb2', 'backblaze_b2' => 'b2',
            default => $normalizedProvider,
        };

        if ($normalizedProvider === '') {
            $normalizedProvider = 'google';
        }

        $trimmedId = trim($fileIdentifier);
        if ($trimmedId === '') {
            return $normalizedProvider;
        }

        // Legacy rows occasionally keep OneDrive item IDs under google provider.
        if ($normalizedProvider === 'google' && str_contains($trimmedId, '!')) {
            return 'onedrive';
        }

        return $normalizedProvider;
    }

    private function normalizeWdDownloadUrl(?string $rawUrl): ?string
    {
        $candidate = trim((string)$rawUrl);
        if ($candidate === '') {
            return null;
        }

        if (filter_var($candidate, FILTER_VALIDATE_URL) !== false) {
            return $candidate;
        }

        $encoded = preg_replace_callback(
            '/[^A-Za-z0-9\-._~:\/?#\[\]@!$&\'()*+,;=%]/',
            static fn(array $m): string => rawurlencode($m[0]),
            $candidate
        );

        if (!is_string($encoded) || $encoded === '') {
            return null;
        }

        return filter_var($encoded, FILTER_VALIDATE_URL) !== false ? $encoded : null;
    }

    private function proxyFullFile(string $url, Request $request): Response
    {
        $rangeHeader = $request->header('Range');

        $headers = [
            'Accept' => '*/*',
            'User-Agent' => self::B2_USER_AGENT,
        ];

        if ($rangeHeader) {
            $headers['Range'] = $rangeHeader;
        }

        $upstream = Http::withHeaders($headers)
            ->withOptions([
                'stream' => true,
                'timeout' => 60,
                'connect_timeout' => 10,
                'verify' => false,
            ])
            ->get($url);

        $status = $upstream->status();

        // ðŸ”¥ copiar headers EXATOS
        $responseHeaders = [
            'Content-Type' => $upstream->header('Content-Type') ?? 'application/octet-stream',
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'no-store',
        ];

        foreach ([
                     'Content-Length',
                     'Content-Range',
                     'Content-Disposition',
                     'ETag',
                     'Last-Modified'
                 ] as $h) {
            if ($upstream->header($h)) {
                $responseHeaders[$h] = $upstream->header($h);
            }
        }

        return response()->stream(function () use ($upstream) {
            $body = $upstream->toPsrResponse()->getBody();
            while (!$body->eof()) {
                echo $body->read(262144);
                if (ob_get_level() > 0) { @ob_flush(); }
                flush();
                if (connection_aborted()) { break; }
            }
            $body->close();
        }, $status, $responseHeaders);
    }

    private function resolveDeviceId(Request $request, bool $strict = false): string
    {
        $raw = (string)(
            $request->input('device_id')
            ?? $request->header('X-Device-ID')
            ?? $request->header('device_id')
            ?? ''
        );
        $normalized = strtoupper(trim($raw));

        if ($normalized === '') {
            if ($strict) {
                abort(400, 'missing_device_id');
            }
            $fallback = substr(sha1((string)$request->ip()), 0, 24);
            return 'WEB-' . strtoupper($fallback);
        }

        return substr($normalized, 0, 64);
    }

    private function resolveBandwidthUser(Request $request, User $ownerUser, object $downloadable): User
    {
        $requestUser = $request->user();
        if ($requestUser instanceof User) {
            return $requestUser;
        }

        return $ownerUser;
    }

    private function resolveOwnerUser(object $downloadable): User
    {
        $candidateIds = array_values(array_unique(array_filter([
            (int)($downloadable->user_id ?? 0),
            (int)($downloadable->requested_user_id ?? 0),
            (int)($downloadable->model->user_id ?? 0),
            (int)($downloadable->model->baseGame->user_id ?? 0),
            15906, // fallback técnico para acervo central
        ], fn($id) => $id > 0)));

        foreach ($candidateIds as $userId) {
            $owner = User::query()->find((int)$userId);
            if ($owner instanceof User) {
                return $owner;
            }
        }

        abort(404, 'owner_user_not_found');
    }

    private function shouldBypassGrantSignature(Request $request): bool
    {
        if (!config('bandwidth.legacy_header_client_bypass_grant_signature', true)) {
            return false;
        }

        // Clientes de console (HB API) podem falhar no preflight de header com query assinada extra.
        // Para evitar 403 intermitente, usamos somente o token padrão do CDN nesse canal.
        if ($request->is('api/hb/*')) {
            return true;
        }

        $ua = strtolower((string)$request->userAgent());
        if ($ua === '') {
            return false;
        }

        return str_contains($ua, 'tinfoil')
            || str_contains($ua, 'awoo')
            || str_contains($ua, 'goldleaf')
            || str_contains($ua, 'dbi');
    }

    private function validateDeviceForAnonymousRequest(Request $request): ?Response
    {
        if ($request->user() instanceof User) {
            return null;
        }

        $versionGate = DeviceAuth::validateMinimumAppVersion($request);
//        if ($versionGate && !($versionGate['ok'] ?? false)) {
//            return response()->json([
//                'error' => $versionGate['error'],
//                'app_version' => $versionGate['app_version'] ?? null,
//                'min_app_version' => $versionGate['min_app_version'] ?? null,
//            ], (int) ($versionGate['code'] ?? 426));
//        }

        $rawDeviceId = (string)(
            $request->input('device_id')
            ?? $request->header('X-Device-ID')
            ?? $request->header('device_id')
            ?? ''
        );

        $normalized = strtoupper(preg_replace('/[^A-F0-9]/i', '', $rawDeviceId));
        if ($normalized === '' || strlen($normalized) < 16) {
            return $this->downloadError($request, 401, 'invalid_device_id');
        }

        $device = DeviceCode::query()
            ->where('device_id', $normalized)
            ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
            ->whereNotNull('user_id')
            ->latest('id')
            ->first();

        if (!$device) {
            return $this->downloadError($request, 403, 'device_not_approved');
        }

        return null;
    }

    private function headDownloadResponse(Request $request, object $downloadable)
    {
        $providerName = strtolower((string)($downloadable->storage_provider ?? ''));
        if (in_array($providerName, ['google', 'onedrive'], true)) {
            try {
                $provider = $this->getProviderForGame($downloadable);
                $ownerUser = $this->resolveOwnerUser($downloadable);
                $directUrl = $this->resolveValidatedCloudDirectUrl(
                    $provider,
                    $ownerUser,
                    (string)$downloadable->url,
                    $downloadable
                );

                if ($directUrl && filter_var($directUrl, FILTER_VALIDATE_URL) !== false) {
                    return response('', 302, [
                        'Location' => $directUrl,
                        'Content-Length' => '0',
                        'Accept-Ranges' => 'bytes',
                        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                        'Pragma' => 'no-cache',
                    ]);
                }
            } catch (Throwable $e) {
                Log::warning('HEAD direct resolution failed; falling back to metadata response.', [
                    'download_id' => (int)($downloadable->id ?? 0),
                    'type' => (string)($downloadable->type ?? ''),
                    'provider' => $providerName,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $fileSize = $this->resolveKnownFileSize($downloadable);
        if ($this->shouldServeResolvedTinyB2RangeLocally($request, $downloadable, $fileSize)) {
            $fileSize = max($fileSize, $this->tinyB2RangeProxyMaxBytes());
        }
        $this->logOutOfBoundsRangeIfAny($request, $downloadable, $fileSize);

        $rangeHeader = trim((string)$request->header('Range', ''));
        $parsedRange = $this->parseByteRangeHeader($rangeHeader);
        if ($fileSize > 0 && $fileSize <= $this->smallRangeCompatMaxFileBytes()) {
            if (!$parsedRange) {
                $finalEnd = max(0, $fileSize - 1);
                return response('', 206, [
                    'Content-Type' => 'application/octet-stream',
                    'Content-Length' => (string)$fileSize,
                    'Content-Range' => "bytes 0-{$finalEnd}/{$fileSize}",
                    'Accept-Ranges' => 'bytes',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma' => 'no-cache',
                    'X-Download-Path' => 'head-range-compat',
                ]);
            }

            $start = (int)$parsedRange['start'];
            $end = $parsedRange['end'] ?? ($fileSize - 1);
            if ($end < $start) {
                $end = $start;
            }

            if ($start >= $fileSize) {
                return response('', 416, [
                    'Content-Range' => "bytes */{$fileSize}",
                    'Content-Length' => '0',
                    'Accept-Ranges' => 'bytes',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma' => 'no-cache',
                ]);
            }

            $finalEnd = min($end, $fileSize - 1);
            $partialLength = $finalEnd - $start + 1;

            return response('', 206, [
                'Content-Type' => 'application/octet-stream',
                'Content-Length' => (string)$partialLength,
                'Content-Range' => "bytes {$start}-{$finalEnd}/{$fileSize}",
                'Accept-Ranges' => 'bytes',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'X-Download-Path' => 'head-range-compat',
            ]);
        }

        return response('', 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string)max(0, $fileSize),
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    private function resolveKnownFileSize(object $downloadable): int
    {
        $dbSize = (int)($downloadable->model->fileSize ?? 0);
        if ($dbSize <= 0) {
            $dbSize = (int)($downloadable->model->size_bytes ?? 0);
        }

        return max(0, $dbSize);
    }

    private function resolveB2SignedUrlSize(string $signedUrl): int
    {
        $signedUrl = trim($signedUrl);
        if ($signedUrl === '') {
            return 0;
        }

        try {
            $head = Http::withOptions([
                'allow_redirects' => ['max' => 3, 'strict' => false, 'referer' => false],
                'http_errors' => false,
                'timeout' => 15,
                'connect_timeout' => 6,
                'verify' => false,
            ])->withHeaders([
                'User-Agent' => self::B2_USER_AGENT,
            ])->head($signedUrl);

            $len = trim((string)$head->header('Content-Length'));
            if ($len !== '' && preg_match('/^\d+$/', $len)) {
                return max(0, (int)$len);
            }
        } catch (Throwable $e) {
            Log::warning('[B2] signed url size HEAD probe failed.', [
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $rangeProbe = Http::withOptions([
                'allow_redirects' => ['max' => 3, 'strict' => false, 'referer' => false],
                'http_errors' => false,
                'timeout' => 15,
                'connect_timeout' => 6,
                'verify' => false,
            ])->withHeaders([
                'Range' => 'bytes=0-0',
                'Accept' => '*/*',
                'User-Agent' => self::B2_USER_AGENT,
            ])->get($signedUrl);

            $contentRange = trim((string)$rangeProbe->header('Content-Range'));
            if (preg_match('/\/(\d+)\s*$/', $contentRange, $match)) {
                return max(0, (int)$match[1]);
            }

            $len = trim((string)$rangeProbe->header('Content-Length'));
            if ($len !== '' && preg_match('/^\d+$/', $len)) {
                return max(0, (int)$len);
            }
        } catch (Throwable $e) {
            Log::warning('[B2] signed url size range probe failed.', [
                'error' => $e->getMessage(),
            ]);
        }

        return 0;
    }

    private function buildB2RequestLogContext(Request $request, object $downloadable, int $knownSize): array
    {
        return [
            'download_id' => (int)($downloadable->id ?? 0),
            'type' => (string)($downloadable->type ?? ''),
            'filename' => (string)($downloadable->filename ?? ''),
            'known_size' => $knownSize,
            'range' => trim((string)$request->header('Range', '')),
            'resolved' => $request->boolean('resolved'),
            'user_agent' => substr((string)$request->userAgent(), 0, 180),
            'device_id' => substr((string)(
                $request->input('device_id')
                ?? $request->header('X-Device-ID')
                ?? ''
            ), 0, 64),
        ];
    }

    private function shouldServeResolvedTinyB2RangeLocally(Request $request, object $downloadable, int $knownSize): bool
    {
        if (Str::lower((string)($downloadable->storage_provider ?? '')) !== 'b2') {
            return false;
        }

        if (!$request->boolean('resolved')) {
            return false;
        }

        if (trim((string)$request->header('Range')) === '') {
            return false;
        }

        return $knownSize > 0 && $knownSize < $this->tinyB2RangeProxyMaxBytes();
    }

    private function tinyB2RangeProxyMaxBytes(): int
    {
        return max(1024, (int)config('homebrew.b2_tiny_range_proxy_max_bytes', 256 * 1024));
    }

    private function upstreamRangePassthroughHeaders($upstream): array
    {
        $headers = [];
        foreach ([
            'ETag',
            'Last-Modified',
            'x-amz-version-id',
            'x-amz-request-id',
            'x-amz-id-2',
        ] as $name) {
            $value = trim((string)$upstream->header($name));
            if ($value !== '') {
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    private function smallRangeCompatMaxFileBytes(): int
    {
        return max(32 * 1024, (int)config('homebrew.range_compat_small_file_max_bytes', 6 * 1024 * 1024));
    }

    private function parseByteRangeHeader(string $rangeHeader): ?array
    {
        $rangeHeader = trim($rangeHeader);
        if ($rangeHeader === '' || !preg_match('/^bytes=(\d+)-(\d*)$/i', $rangeHeader, $matches)) {
            return null;
        }

        return [
            'start' => (int)$matches[1],
            'end' => $matches[2] === '' ? null : (int)$matches[2],
        ];
    }

    private function logOutOfBoundsRangeIfAny(Request $request, object $downloadable, int $knownSize): void
    {
        $rangeHeader = trim((string)$request->header('Range', ''));
        if ($rangeHeader === '' || $knownSize <= 0) {
            return;
        }

        if (!preg_match('/bytes=(\d+)-(\d*)/i', $rangeHeader, $m)) {
            return;
        }

        $start = (int)$m[1];
        if ($start >= $knownSize) {
            Log::warning('Out-of-bounds range requested.', [
                'download_id' => (int)$downloadable->id,
                'type' => (string)$downloadable->type,
                'range' => $rangeHeader,
                'known_size' => $knownSize,
                'user_agent' => substr((string)$request->userAgent(), 0, 180),
            ]);
        }
    }

    private function downloadError(Request $request, int $status, string $error): Response
    {
        [$errorCode, $errorMessage] = $this->normalizeDownloadError($status, $error);

        if ($request->is('api/*') || $request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'ok' => false,
                'error' => $errorCode,
                'message' => $errorMessage,
                'user_message' => $errorMessage,
            ], $status);
        }

        $headers = [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Download-Error' => $errorCode,
            'X-Download-Error-Code' => $errorCode,
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ];

        if ($status === 429) {
            $headers['Retry-After'] = $errorCode === 'wd_proxy_rate_limited' ? '120' : '3600';
        }

        $quotaSnapshot = $this->resolveQuotaErrorSnapshot($request);
        if ($quotaSnapshot !== null) {
            $headers = array_merge($headers, [
                'X-Premium-Active' => $quotaSnapshot['premium_active'] ? '1' : '0',
                'X-Quota-Window' => $quotaSnapshot['window_key'],
                'X-Quota-Limit-Bytes' => (string)$quotaSnapshot['quota_limit_bytes'],
                'X-Quota-Used-Bytes' => (string)$quotaSnapshot['quota_used_bytes'],
                'X-Quota-Bonus-Bytes' => (string)$quotaSnapshot['bonus_bytes'],
                'X-Quota-Remaining-Bytes' => (string)$quotaSnapshot['quota_remaining_total_bytes'],
            ]);
        }

        $body = "ERROR {$errorCode}\n{$errorMessage}\n";
        if ($quotaSnapshot !== null && in_array($errorCode, ['monthly_bandwidth_quota_exceeded', 'insufficient_bandwidth_for_download'], true)) {
            $body .= sprintf(
                "QUOTA window=%s premium=%s limit_bytes=%d used_bytes=%d bonus_bytes=%d remaining_bytes=%d\n",
                $quotaSnapshot['window_key'],
                $quotaSnapshot['premium_active'] ? '1' : '0',
                $quotaSnapshot['quota_limit_bytes'],
                $quotaSnapshot['quota_used_bytes'],
                $quotaSnapshot['bonus_bytes'],
                $quotaSnapshot['quota_remaining_total_bytes'],
            );
        }

        return response($body, $status, $headers);
    }

    /**
     * @return array{
     *   premium_active:bool,
     *   window_key:string,
     *   quota_limit_bytes:int,
     *   quota_used_bytes:int,
     *   bonus_bytes:int,
     *   quota_remaining_total_bytes:int
     * }|null
     */
    private function resolveQuotaErrorSnapshot(Request $request): ?array
    {
        $user = $request->user();

        if (!$user) {
            $deviceId = strtoupper((string)(
                $request->input('device_id')
                ?? $request->header('X-Device-ID')
                ?? $request->header('Device-Id')
                ?? ''
            ));

            if ($deviceId !== '') {
                $device = DeviceCode::query()
                    ->where('device_id', $deviceId)
                    ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
                    ->latest('id')
                    ->first();

                if ($device) {
                    $user = User::find((int)$device->user_id);
                }
            }
        }

        if (!$user) {
            return null;
        }

        $windowKey = now()->format('Y-m');
        $window = UsageWindow::query()
            ->where('user_id', (int)$user->id)
            ->where('window_key', $windowKey)
            ->first();

        $quotaLimit = max(0, (int)($window->bytes_limit ?? 0));
        $quotaUsed = max(0, (int)($window->bytes_used ?? 0));
        $bonus = max(0, (int)$this->bandwidthQuotaService->activeCreditBytes((int)$user->id));
        $remaining = $window
            ? max(0, (int)$this->bandwidthQuotaService->totalRemainingQuota((int)$user->id, $window))
            : $bonus;

        return [
            'premium_active' => (bool)$user->hasAnnualPremiumAccess(),
            'window_key' => $windowKey,
            'quota_limit_bytes' => $quotaLimit,
            'quota_used_bytes' => $quotaUsed,
            'bonus_bytes' => $bonus,
            'quota_remaining_total_bytes' => $remaining,
        ];
    }

    private function normalizeDownloadError(int $status, string $error): array
    {
        $raw = trim($error);
        if ($raw === '') {
            $raw = 'download_error';
        }

        $lower = strtolower($raw);

        if ($lower === 'insufficient_bandwidth_for_download' || $lower === 'no available bandwidth for this download.') {
            return ['insufficient_bandwidth_for_download', 'Nao ha banda disponivel para este download no momento.'];
        }
        if ($lower === 'wd_proxy_rate_limited') {
            return ['wd_proxy_rate_limited', 'Proxy temporario do WD em alta carga. Tente novamente em alguns minutos.'];
        }
        if ($lower === 'monthly bandwidth quota exceeded.' || $lower === 'monthly_bandwidth_quota_exceeded' || $status === 429) {
            return ['monthly_bandwidth_quota_exceeded', 'Seu limite de downloads foi atingido no momento. Tente novamente mais tarde.'];
        }
        if ($lower === 'invalid_device_id') {
            return ['invalid_device_id', 'Nao foi possivel validar este console. RefaÃ§a o login no app e tente novamente.'];
        }
        if ($lower === 'device_not_approved') {
            return ['device_not_approved', 'Este console ainda nao foi autorizado para downloads.'];
        }
        if ($lower === 'premium_required') {
            return ['premium_required', 'Este download esta disponivel apenas na biblioteca premium.'];
        }
        if ($lower === 'file_not_found') {
            return ['file_not_found', 'Este arquivo nao esta mais disponivel no momento.'];
        }
        if ($lower === 'file_unavailable') {
            return ['file_unavailable', 'Este arquivo esta indisponivel no momento.'];
        }
        if ($lower === 'corrupt_remote_file') {
            return ['corrupt_remote_file', 'O arquivo remoto parece incompleto. Tente novamente em alguns minutos.'];
        }
        if ($lower === 'download_internal_error') {
            return ['download_internal_error', 'Nao foi possivel preparar o download agora. Tente novamente em instantes.'];
        }

        $normalizedCode = preg_replace('/[^a-z0-9_]+/', '_', $lower);
        $normalizedCode = trim((string)$normalizedCode, '_');
        if ($normalizedCode === '') {
            $normalizedCode = 'download_error';
        }

        return [$normalizedCode, 'Nao foi possivel concluir o download agora. Tente novamente.'];
    }

    private function rememberUnavailableContent(string $type, int $id): void
    {
        if (!in_array($type, ['update', 'dlc'], true) || $id <= 0) {
            return;
        }

        // Hide recently broken items from hb listings for a short window.
        \Illuminate\Support\Facades\Cache::put(
            $this->unavailableContentCacheKey($type, $id),
            true,
            now()->addHours(6)
        );
    }

    private function forgetUnavailableContent(string $type, int $id): void
    {
        if (!in_array($type, ['update', 'dlc'], true) || $id <= 0) {
            return;
        }

        \Illuminate\Support\Facades\Cache::forget(
            $this->unavailableContentCacheKey($type, $id)
        );
    }

    private function unavailableContentCacheKey(string $type, int $id): string
    {
        return 'hb:content:unavailable:' . strtolower(trim($type)) . ':' . $id;
    }

    private function resolveValidatedCloudDirectUrl(object $provider, User $ownerUser, string $fileId, ?object $downloadable = null): ?string
    {
        $providerName = $provider instanceof OneDriveProvider ? 'onedrive' : 'google';
        $directUrl = $provider->createPublicLink($ownerUser, $fileId);
        if (!$directUrl || filter_var($directUrl, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        if ($providerName === 'google') {
            // Homebrew clients consume Google downloads directly with backend-issued token.
            // Server-side probing can return false 403 due IP/token context mismatch.
            return $directUrl;
        }

        $probe = $this->probeCloudDirectUrl($directUrl);
        if ($probe['ok']) {
            return $directUrl;
        }

        if (!in_array((int)$probe['status'], [401, 403], true)) {
            Log::warning('Cloud direct URL probe failed without token refresh retry.', [
                'provider' => $providerName,
                'owner_user_id' => (int)$ownerUser->id,
                'download_id' => (int)($downloadable->id ?? 0),
                'type' => (string)($downloadable->type ?? ''),
                'status' => (int)$probe['status'],
            ]);
            return null;
        }

        // 401/403 no probe normalmente indica token/permissÃ£o invÃ¡lida para o dono.
        // Tentamos um refresh explÃ­cito e regeramos o link antes de desistir.
        $freshOwner = User::query()->find((int)$ownerUser->id) ?: $ownerUser;
        if ($provider instanceof OneDriveProvider) {
            $this->forceRefreshOneDriveOwnerToken($freshOwner);
        } else {
            $provider->ensureBearer($freshOwner);
        }

        $retryUrl = $provider->createPublicLink($freshOwner, $fileId);
        if (!$retryUrl || filter_var($retryUrl, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $retryProbe = $this->probeCloudDirectUrl($retryUrl);
        if ($retryProbe['ok']) {
            return $retryUrl;
        }

        Log::warning('Cloud direct URL remains inaccessible after owner token refresh retry.', [
            'provider' => $providerName,
            'owner_user_id' => (int)$ownerUser->id,
            'download_id' => (int)($downloadable->id ?? 0),
            'type' => (string)($downloadable->type ?? ''),
            'first_status' => (int)$probe['status'],
            'retry_status' => (int)$retryProbe['status'],
        ]);

        return null;
    }

    private function probeCloudDirectUrl(string $url): array
    {
        try {
            $response = Http::withOptions([
                'allow_redirects' => ['max' => 5, 'strict' => false, 'referer' => false],
                'http_errors' => false,
                'timeout' => 12,
                'connect_timeout' => 6,
                'verify' => false,
            ])->withHeaders([
                'Range' => 'bytes=0-0',
                'Accept' => '*/*',
                'User-Agent' => 'NPShop-CloudProbe/1.0',
            ])->get($url);

            $status = (int)$response->status();
            $ok = ($status >= 200 && $status < 400);

            return ['ok' => $ok, 'status' => $status];
        } catch (Throwable $e) {
            Log::warning('Cloud direct URL probe request failed.', [
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'status' => 0];
        }
    }

    private function forceRefreshOneDriveOwnerToken(User $ownerUser): bool
    {
        $tokenData = json_decode((string)$ownerUser->onedrive_token, true) ?: [];
        $refreshToken = trim((string)($tokenData['refresh_token'] ?? ''));
        if ($refreshToken === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post('https://login.microsoftonline.com/common/oauth2/v2.0/token', [
                    'client_id' => (string)config('services.onedrive.client_id', ''),
                    'client_secret' => (string)config('services.onedrive.client_secret', ''),
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $refreshToken,
                ]);

            if (!$response->successful()) {
                return false;
            }

            $newToken = $response->json();
            if (!is_array($newToken) || empty($newToken['access_token'])) {
                return false;
            }

            $newToken['created'] = time();
            $newToken['refresh_token'] = (string)($newToken['refresh_token'] ?? $refreshToken);
            $ownerUser->onedrive_token = json_encode($newToken);
            $ownerUser->save();

            return true;
        } catch (Throwable $e) {
            Log::warning('Forced OneDrive owner token refresh failed.', [
                'owner_user_id' => (int)$ownerUser->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    private function guardAgainstTruncatedNsp(User $ownerUser, B2StorageProvider $provider, object $downloadable, int $knownSize): void
    {
        $filename = strtolower((string)($downloadable->filename ?? ''));
        if (!str_ends_with($filename, '.nsp')) {
            return;
        }

        $url = $provider->createPublicLink($ownerUser, (string)$downloadable->url);
        if (!$url) {
            return;
        }

        try {
            $response = Http::withOptions([
                'allow_redirects' => ['max' => 5, 'strict' => false, 'referer' => false],
                'http_errors' => false,
                'timeout' => 20,
                'connect_timeout' => 8,
                'verify' => false,
            ])->withHeaders([
                'Range' => 'bytes=0-32767',
            ])->get($url);

            $blob = (string)$response->body();
            $requiredEnd = $this->extractPfs0RequiredEnd($blob);
            if ($requiredEnd <= 0 || $knownSize <= 0) {
                return;
            }

            if ($requiredEnd > $knownSize) {
                Log::error('Corrupt/truncated NSP detected before redirect.', [
                    'download_id' => (int)($downloadable->id ?? 0),
                    'type' => (string)($downloadable->type ?? ''),
                    'filename' => (string)($downloadable->filename ?? ''),
                    'known_size' => $knownSize,
                    'required_end' => $requiredEnd,
                ]);
                return;
            }
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('NSP preflight sanity check skipped due to probe failure.', [
                'download_id' => (int)($downloadable->id ?? 0),
                'type' => (string)($downloadable->type ?? ''),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function extractPfs0RequiredEnd(string $blob): int
    {
        if (strlen($blob) < 0x10) {
            return 0;
        }

        if (substr($blob, 0, 4) !== 'PFS0') {
            return 0;
        }

        $fileCount = $this->readUInt32LE($blob, 4);
        $stringTableSize = $this->readUInt32LE($blob, 8);
        if ($fileCount <= 0 || $fileCount > 512) {
            return 0;
        }

        $entriesOffset = 0x10;
        $entriesSize = $fileCount * 0x18;
        $dataOffset = $entriesOffset + $entriesSize + $stringTableSize;
        if (strlen($blob) < ($entriesOffset + $entriesSize)) {
            return 0;
        }

        $maxEnd = 0;
        for ($i = 0; $i < $fileCount; $i++) {
            $entryOffset = $entriesOffset + ($i * 0x18);
            $fileOffset = $this->readUInt64LE($blob, $entryOffset);
            $fileSize = $this->readUInt64LE($blob, $entryOffset + 8);
            if ($fileSize <= 0) {
                continue;
            }

            $end = $dataOffset + $fileOffset + $fileSize;
            if ($end > $maxEnd) {
                $maxEnd = $end;
            }
        }

        return $maxEnd;
    }

    private function readUInt32LE(string $blob, int $offset): int
    {
        $chunk = substr($blob, $offset, 4);
        if (strlen($chunk) !== 4) {
            return 0;
        }
        $value = unpack('Vv', $chunk);
        return (int)($value['v'] ?? 0);
    }

    private function readUInt64LE(string $blob, int $offset): int
    {
        $chunk = substr($blob, $offset, 8);
        if (strlen($chunk) !== 8) {
            return 0;
        }

        $parts = unpack('Vlow/Vhigh', $chunk);
        $low = (int)($parts['low'] ?? 0);
        $high = (int)($parts['high'] ?? 0);

        return (int)($low + ($high * 4294967296));
    }

    private function isCorruptRemoteFileError(Throwable $e): bool
    {
        return str_contains(strtolower($e->getMessage()), 'corrupt_remote_file');
    }

    /**
     * @param array<int,string> $mirrors
     * @return array<int,string>
     */
    private function buildPreferredB2Mirrors(array $mirrors): array
    {
        $normalized = [];

        foreach ($mirrors as $mirror) {
            $mirror = rtrim(trim((string) $mirror), '/');
            if ($mirror === '') {
                continue;
            }

            $normalized[] = $mirror;

            $parts = parse_url($mirror);
            $host = strtolower((string) ($parts['host'] ?? ''));
            if ($host === 'shop.magicmonkei.com') {
                $scheme = (string) ($parts['scheme'] ?? 'http');
                $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
                $path = (string) ($parts['path'] ?? '');
                $query = isset($parts['query']) ? '?' . (string) $parts['query'] : '';
                $rewritten = rtrim("{$scheme}://magic.magicmonkei.com{$port}{$path}{$query}", '/');
                if ($rewritten !== '') {
                    array_unshift($normalized, $rewritten);
                }
            }
        }

        return array_values(array_unique(array_filter($normalized)));
    }

    private function buildB2SearchEndpoint(string $baseUrl, string $path): string
    {
        $base = rtrim(trim($baseUrl), '/');
        if ($path === '/' || $path === '') {
            return $base;
        }

        if (str_ends_with($base, '/search')) {
            $legacy = preg_replace('#/search$#', $path, $base);
            if (is_string($legacy) && $legacy !== '') {
                return $legacy;
            }
        }

        return $base . $path;
    }

    private function resolveB2SearchTerm(object $downloadable): string
    {
        $candidates = [
            (string)($downloadable->filename ?? ''),
            (string)($downloadable->model->filename ?? ''),
            (string)($downloadable->model->title ?? ''),
            (string)($downloadable->model->game->title ?? ''),
            (string)($downloadable->model->baseGame->title ?? ''),
            (string)($downloadable->url ?? ''),
            (string)($downloadable->model->url ?? ''),
        ];

        foreach ($candidates as $candidate) {
            $clean = $this->normalizeB2SearchTermCandidate($candidate);
            if ($clean === '') {
                continue;
            }

            if ($clean !== '') {
                return $clean;
            }
        }

        return '';
    }

    private function shouldPadSmallRangeResponse(Request $request, int $start, int $requestedEnd, int $actualSize): bool
    {
        if ($start != 0) {
            return false;
        }
        if ($requestedEnd != 262143) {
            return false;
        }
        if ($actualSize <= 0 || $actualSize >= 262144) {
            return false;
        }
        $ua = strtolower((string)$request->userAgent());
        if ($ua === '' || !str_contains($ua, 'nintendo switch')) {
            return false;
        }
        return true;
    }

    private function resolveB2BaseTitleId(object $downloadable): string
    {
        return strtoupper(trim((string)(
            $downloadable->model->base_title_id
            ?? $downloadable->model->titleid
            ?? ''
        )));
    }

    private function pickB2AssetUrl(object $downloadable, array $item): ?string
    {
        if (($downloadable->type ?? 'game') === 'game') {
            $url = (string)($item['url'] ?? '');
            return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
        }

        $candidates = $downloadable->type === 'update'
            ? (array)($item['updates'] ?? [])
            : (array)($item['dlcs'] ?? []);

        $targetPath = $this->normalizeRemotePath((string)parse_url((string)($downloadable->url ?? $downloadable->model->url ?? ''), PHP_URL_PATH));
        $targetFilename = $this->normalizeRemoteName((string)($downloadable->filename ?? $downloadable->model->filename ?? ''));
        $targetVersion = $this->extractVersionToken(
            (string)($downloadable->filename ?? $downloadable->model->filename ?? ''),
            (string)($downloadable->url ?? $downloadable->model->url ?? '')
        );
        $targetIds = array_filter(array_unique(array_map(
            fn($value) => $this->normalizeTitleId($value),
            [
                $downloadable->model->program_id ?? null,
                $downloadable->model->titleid ?? null,
                $this->extractTitleIdToken(
                    (string)($downloadable->filename ?? $downloadable->model->filename ?? ''),
                    (string)($downloadable->url ?? $downloadable->model->url ?? '')
                ),
            ]
        )));

        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }

            $url = (string)($candidate['url'] ?? '');
            $candidatePath = $this->normalizeRemotePath((string)parse_url($url, PHP_URL_PATH));
            $candidateFilename = $this->normalizeRemoteName((string)basename($candidatePath));
            $candidateId = $this->normalizeTitleId($candidate['id'] ?? null);
            $candidateVersion = $this->extractVersionToken($url);

            if ($targetPath !== '' && $candidatePath === $targetPath) {
                return $url;
            }

            if ($targetFilename !== '' && $candidateFilename === $targetFilename) {
                return $url;
            }

            if (
                !empty($targetIds)
                && $candidateId !== ''
                && in_array($candidateId, $targetIds, true)
                && ($targetVersion === '' || $candidateVersion === '' || $candidateVersion === $targetVersion)
            ) {
                return $url;
            }
        }

        return null;
    }

    private function normalizeB2SearchTermCandidate(?string $candidate): string
    {
        $clean = rawurldecode(trim((string)$candidate));
        if ($clean === '') {
            return '';
        }

        $clean = basename($clean);
        $clean = preg_replace('/\.[A-Za-z0-9]{2,5}$/', '', $clean) ?: $clean;
        $clean = preg_replace('/\[[^\]]+\]/', ' ', $clean) ?: $clean;
        $clean = preg_replace('/\s+\([\d\.,]+\s*(KB|MB|GB)\)$/i', '', $clean) ?: $clean;
        $clean = preg_replace('/\s+\((?:nsw2u|nxbrew|tinfoil|sudachi|b2|bunny|google|onedrive|mirror)\)$/i', '', $clean) ?: $clean;
        $clean = preg_replace('/\s+\([^)]{1,24}\)$/', '', $clean) ?: $clean;
        $clean = trim((string)preg_replace('/\s+/', ' ', $clean));

        return $clean;
    }

    private function normalizeRemotePath(?string $value): string
    {
        $decoded = rawurldecode(trim((string)$value));
        return strtolower($decoded);
    }

    private function normalizeRemoteName(?string $value): string
    {
        $decoded = rawurldecode(trim((string)$value));
        return strtolower(basename($decoded));
    }

    private function normalizeTitleId(mixed $value): string
    {
        $normalized = strtoupper(trim((string)$value));
        return preg_match('/^[A-F0-9]{16}$/', $normalized) ? $normalized : '';
    }

    private function extractTitleIdToken(string ...$values): string
    {
        foreach ($values as $value) {
            if (preg_match('/\[([A-F0-9]{16})\]/i', rawurldecode($value), $matches)) {
                return strtoupper($matches[1]);
            }
        }

        return '';
    }

    private function extractVersionToken(string ...$values): string
    {
        foreach ($values as $value) {
            if (preg_match('/\[v(\d+)\]/i', rawurldecode($value), $matches)) {
                return $matches[1];
            }
        }

        return '';
    }

    private function isSourceAccessibleProbe(string $provider, string $fileId, $model = null): bool
    {
        $provider = strtolower(trim($provider)) ?: 'google';
        $provider = match ($provider) {
            'backblaze', 'backblazeb2', 'backblaze_b2' => 'b2',
            default => $provider,
        };
        if ($fileId === '') return false;

        if (in_array($provider, ['b2', 'local'], true)) {
            if (filter_var($fileId, FILTER_VALIDATE_URL)) {
                $cacheKey = 'url_probe:' . md5($fileId);
                $cached = Cache::get($cacheKey);
                if ($cached !== null) {
                    return (bool) $cached;
                }
                try {
                    $res = Http::timeout(3)->head($fileId);
                    $ok = $res->successful();
                    if (!$ok) {
                        Log::warning('hb_download_mirror_check_failed', [
                            'provider' => $provider,
                            'url' => $fileId,
                            'status' => $res->status(),
                            'reason' => 'http_not_successful',
                        ]);
                    }
                    // Cacheia SUCESSO por 24h; FALHA só por 2min — uma sonda que
                    // falha por transiente (CDN lento/rate-limit/5xx) NÃO pode
                    // bloquear o download daquele jogo o dia inteiro.
                    Cache::put($cacheKey, $ok, $ok ? now()->addMinutes(1440) : now()->addMinutes(2));
                    return $ok;
                } catch (\Throwable $e) {
                    return true; // Falha na sonda (timeout) não bloqueia o mirror
                }
            }
        }

        return true;
    }
}
