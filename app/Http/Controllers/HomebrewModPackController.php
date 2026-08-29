<?php

namespace App\Http\Controllers;

use App\Models\HbModPack;
use App\Services\DeviceAuth;
use App\Services\HbModPackService;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class HomebrewModPackController extends Controller
{
    public function __construct(
        private readonly DeviceAuth $deviceAuth,
        private readonly HbModPackService $service
    ) {
    }

    public function resolve(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!($auth['ok'] ?? false)) {
            return response()->json(DeviceAuth::errorPayload($auth, true), (int) ($auth['code'] ?? 401));
        }

        $payload = $request->validate([
            'title_id' => 'required|string|max:64',
            'build_id' => 'nullable|string|max:64',
            'bid' => 'nullable|string|max:64',
            'include_all' => 'nullable',
            'mod_id' => 'nullable|string|max:128',
            'slug' => 'nullable|string|max:128',
        ]);

        $requestedBuildId = (string) ($payload['build_id'] ?? $payload['bid'] ?? '');
        $requestedModId = (string) ($payload['mod_id'] ?? $payload['slug'] ?? '');
        $includeAll = $this->booleanInput($payload['include_all'] ?? false);
        $appVersion = (string) ($auth['app_version'] ?? '');
        $cacheKey = 'hb:mods:resolve:' . md5(json_encode([
            'title_id' => (string) $payload['title_id'],
            'build_id' => $requestedBuildId,
            'include_all' => $includeAll,
            'mod_id' => $requestedModId,
            'app_version' => $appVersion,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $resolved = Cache::remember($cacheKey, now()->addMinutes(5), fn () => $this->service->resolve(
            titleId: (string) $payload['title_id'],
            buildId: $requestedBuildId,
            includeAll: $includeAll,
            appVersion: $appVersion,
            modId: $requestedModId
        ));

        $status = match ($resolved['error'] ?? null) {
            'invalid_title_id' => 422,
            'no_mod_packs_found' => 404,
            default => 200,
        };

        return response()->json($resolved, $status);
    }

    public function download(Request $request, HbModPack $pack)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!($auth['ok'] ?? false)) {
            return response()->json(DeviceAuth::errorPayload($auth, true), (int) ($auth['code'] ?? 401));
        }

        if (!$pack->is_active) {
            return response()->json([
                'ok' => false,
                'error' => 'mod_pack_inactive',
                'user_message' => 'Mod indisponivel.',
            ], 404);
        }

        $entry = collect(is_array($pack->files) ? $pack->files : [])
            ->first(fn ($item) => is_array($item) && strtolower((string) ($item['type'] ?? 'zip')) === 'zip');
        if (!is_array($entry)) {
            return response()->json([
                'ok' => false,
                'error' => 'mod_pack_file_missing',
                'user_message' => 'Arquivo do mod nao encontrado.',
            ], 404);
        }

        $path = ltrim((string) ($entry['path'] ?? ''), '/');
        $name = trim((string) ($entry['name'] ?? '')) ?: ($pack->slug . '.zip');
        $candidatePaths = $this->storagePathCandidates($path);
        foreach ($candidatePaths as $candidatePath) {
            if ($candidatePath === '') {
                continue;
            }
            try {
                $disk = Storage::disk('b2');
                if (!$disk->exists($candidatePath)) {
                    continue;
                }
                $temporaryRedirect = $this->buildTemporaryB2Redirect($candidatePath);
                if ($temporaryRedirect !== null) {
                    return $temporaryRedirect;
                }
                return $disk->download($candidatePath, $name, ['Content-Type' => 'application/zip']);
            } catch (\Throwable $e) {
                // Try next B2 candidate path.
            }
        }

        return response()->json([
            'ok' => false,
            'error' => 'mod_pack_file_missing',
            'user_message' => 'Arquivo do mod nao encontrado no B2.',
            'pack_id' => (int) $pack->id,
        ], 404);
    }

    public function status(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!($auth['ok'] ?? false)) {
            return response()->json(DeviceAuth::errorPayload($auth, true), (int) ($auth['code'] ?? 401));
        }

        $payload = $request->validate([
            'titles' => 'required|array|max:200',
            'titles.*.title_id' => 'required|string|size:16',
            'titles.*.active_build_id' => 'nullable|string|max:64',
            'titles.*.active_bid' => 'nullable|string|max:64',
            'titles.*.local_pack_versions' => 'nullable|array|max:64',
            'titles.*.local_pack_versions.*' => 'nullable|string|max:64',
        ]);

        $appVersion = (string) ($auth['app_version'] ?? '');
        $cacheKey = 'hb:mods:status:' . md5(json_encode([
            'titles' => $payload['titles'],
            'app_version' => $appVersion,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $status = Cache::remember($cacheKey, now()->addMinutes(2), fn () => $this->service->status(
            titles: $payload['titles'],
            appVersion: $appVersion
        ));
        $status['cache_ttl_seconds'] = 120;

        return response()->json($status);
    }

    public function index(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!($auth['ok'] ?? false)) {
            return response()->json(DeviceAuth::errorPayload($auth, true), (int) ($auth['code'] ?? 401));
        }

        $payload = $request->validate([
            'title_id' => 'required|string|max:64',
            'build_id' => 'nullable|string|max:64',
            'bid' => 'nullable|string|max:64',
            'mod_id' => 'nullable|string|max:128',
            'slug' => 'nullable|string|max:128',
        ]);

        $requestedBuildId = (string) ($payload['build_id'] ?? $payload['bid'] ?? '');
        $requestedModId = (string) ($payload['mod_id'] ?? $payload['slug'] ?? '');
        $appVersion = (string) ($auth['app_version'] ?? '');
        $cacheKey = 'hb:mods:list:' . md5(json_encode([
            'title_id' => (string) $payload['title_id'],
            'build_id' => $requestedBuildId,
            'mod_id' => $requestedModId,
            'app_version' => $appVersion,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $resolved = Cache::remember($cacheKey, now()->addMinutes(5), fn () => $this->service->resolve(
            titleId: (string) $payload['title_id'],
            buildId: $requestedBuildId,
            includeAll: true,
            appVersion: $appVersion,
            modId: $requestedModId
        ));
        $resolved['cache_ttl_seconds'] = 300;

        $status = match ($resolved['error'] ?? null) {
            'invalid_title_id' => 422,
            'no_mod_packs_found' => 404,
            default => 200,
        };

        return response()->json($resolved, $status);
    }
    private function storagePathCandidates(string $path): array
    {
        $path = ltrim(trim($path), '/');
        if ($path === '') {
            return [];
        }

        $candidates = [$path];
        if (str_starts_with($path, 'mods/')) {
            $candidates[] = 'site/' . $path;
        }
        if (str_starts_with($path, 'site/mods/')) {
            $candidates[] = substr($path, 5);
        }

        return array_values(array_unique($candidates));
    }

    private function booleanInput(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        $normalized = strtolower(trim((string) $value));
        return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
    }

    private function buildTemporaryB2Redirect(string $path): ?\Illuminate\Http\RedirectResponse
    {
        try {
            /** @var B2StorageProvider $b2 */
            $b2 = app(B2StorageProvider::class);
            $signedUrl = $b2->temporaryOriginUrl($path, 6 * 3600);
            if ($signedUrl === '') {
                return null;
            }

            return redirect()->away($signedUrl);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function publicIndex(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        $packs = $this->service->list(
            term: $term,
            limit: 12
        );

        return view('mod-packs.public', [
            'packs' => $packs,
            'searchTerm' => $term,
        ]);
    }

    public function publicShow(HbModPack $pack)
    {
        abort_unless((bool) $pack->is_active, 404);

        return view('mod-packs.show', [
            'pack' => $pack,
        ]);
    }

    public function publicByTitleId(string $titleId)
    {
        $normalized = nps_normalize_titleid($titleId);
        if ($normalized === null) {
            throw new NotFoundHttpException();
        }

        $packs = $this->service->listByTitleId(
            titleId: $normalized,
            limit: 24
        );

        return view('mod-packs.by-title', [
            'packs' => $packs,
            'titleId' => $normalized,
        ]);
    }
}
