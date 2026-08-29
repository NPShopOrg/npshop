<?php

namespace App\Http\Controllers;

use App\Jobs\VerifyCloudSavesJob;
use App\Models\ConsoleState;
use App\Models\Save;
use App\Models\SaveVerificationItem;
use App\Services\SaveCloudVerificationService;
use App\Services\SaveRetentionSanitizerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SaveController extends Controller
{
    public function index(Request $req)
    {
        $userId = \Auth::user()->id;
        $gdHasCoverUrl = Schema::hasColumn('gamedata', 'cover_url');
        $gdHasImage = Schema::hasColumn('gamedata', 'image');
        $rmHasCoverUrl = Schema::hasColumn('retro_game_metadata', 'cover_url');

        $gdImageExpr = $gdHasImage ? 'MAX(gd.image)' : 'NULL';
        $gdCoverExpr = $gdHasCoverUrl ? 'MAX(gd.cover_url)' : 'NULL';
        $rmCoverExpr = $rmHasCoverUrl ? 'MAX(rm.cover_url)' : 'NULL';

        // Agregados por jogo (title_id)
        $items = DB::table('saves as s')
            ->selectRaw('
                s.title_id,
                COALESCE(MAX(s.game_name), "")       as game_name,
                COUNT(*)                              as files_count,
                SUM(s.size_bytes)                     as total_size,
                MAX(s.updated_at)                     as last_at,
                COUNT(s.progress_percent)             as progress_tracked_count,
                ROUND(AVG(s.progress_percent), 1)     as progress_avg_percent,
                MAX(s.progress_percent)               as progress_best_percent,
                MAX(g.console)                        as console_name,
                COALESCE(
                    MAX(g.image),
                    ' . $gdImageExpr . ',
                    ' . $gdCoverExpr . ',
                    ' . $rmCoverExpr . '
                )                                     as icon_url,
                COALESCE(
                    MAX(g.banner),
                    ' . $gdCoverExpr . ',
                    ' . $rmCoverExpr . ',
                    MAX(g.image),
                    ' . $gdImageExpr . '
                )                                     as banner_url
            ')
            ->leftJoin('games as g', function ($join) use ($userId) {
                $join->on('g.titleid', '=', 's.title_id')
                    ->where('g.user_id', '=', $userId)
                    ->where('g.status', '=', 'active');
            })
            ->leftJoin('gamedata as gd', 'gd.titleid', '=', 's.title_id')
            ->leftJoin('retro_game_metadata as rm', 'rm.titleid', '=', 's.title_id')
            ->where('s.user_id', $userId)
            ->groupBy('s.title_id')
            ->orderByDesc('last_at')
            ->get();

        // Todos os arquivos de save desse usuário para o colapso
        $allFiles = DB::table('saves')
            ->where('user_id', $userId)
            ->select([
                'id',
                'title_id',
                'game_name',
                'slot_name',
                'size_bytes',
                'sha256',
                'path',
                'gdrive_file_id',
                'gdrive_path',
                'storage_provider',
                'content_type',
                'save_data_size',
                'journal_size',
                'save_revision',
                'save_timestamp',
                'save_space_id',
                'owner_id',
                'device_id',
                'parsed_format',
                'parsed_tools',
                'parsed_profiles',
                'parsed_stats',
                'progress_percent',
                'progress_updated_at',
                'created_at',
                'updated_at',
                // cloud save NATIVO (NSO/olsc): sem estes a view não sabe distinguir e o card
                // mostraria "B2"/"Desconhecido" em vez do selo NSO.
                'save_format',
                'backup_origin',
            ])
            ->orderByDesc('created_at')
            ->get();

        $slotProfilesByDevice = [];
        $slotProfilesGlobal = [];
        $deviceKeys = $allFiles
            ->pluck('device_id')
            ->map(fn ($id) => strtoupper(trim((string) $id)))
            ->filter()
            ->unique()
            ->values();
        if ($deviceKeys->isNotEmpty()) {
            $states = ConsoleState::query()
                ->whereIn(DB::raw('UPPER(device_id)'), $deviceKeys->all())
                ->orderByDesc('report_at')
                ->orderByDesc('id')
                ->get(['device_id', 'accounts', 'report_at']);

            $seenDevices = [];
            $normalizeAccountUid = static fn (?string $value): string => strtoupper(preg_replace('/[^A-F0-9]/', '', (string) $value));
            foreach ($states as $state) {
                $deviceKey = strtoupper(trim((string) $state->device_id));
                if ($deviceKey === '' || isset($seenDevices[$deviceKey])) {
                    continue;
                }
                $seenDevices[$deviceKey] = true;

                $accounts = is_array($state->accounts) ? $state->accounts : [];
                foreach ($accounts as $account) {
                    if (!is_array($account)) {
                        continue;
                    }
                    $uid = $normalizeAccountUid((string) ($account['account_uid'] ?? ''));
                    if ($uid === '') {
                        continue;
                    }

                    $name = trim((string) ($account['nickname'] ?? ''));
                    if ($name === '') {
                        $name = __('Perfil :id', ['id' => Str::limit($uid, 10, '...')]);
                    }

                    $avatarRaw = trim((string) ($account['profile_image_jpeg_b64'] ?? ''));
                    $avatar = null;
                    if ($avatarRaw !== '') {
                        $avatar = str_starts_with($avatarRaw, 'data:')
                            ? $avatarRaw
                            : 'data:image/jpeg;base64,' . $avatarRaw;
                    }

                    $profile = [
                        'name' => $name,
                        'avatar' => $avatar,
                        'uid' => $uid,
                    ];

                    $slotProfilesByDevice[$deviceKey][$uid] = $profile;
                    if (!isset($slotProfilesGlobal[$uid])) {
                        $slotProfilesGlobal[$uid] = $profile;
                    }
                }
            }
        }

        $filesByTitleId = $allFiles->groupBy('title_id');
        $decodeArray = static function ($value): array {
            if (is_array($value)) {
                return $value;
            }
            if ($value instanceof \stdClass) {
                return (array)$value;
            }
            if (is_string($value) && trim($value) !== '') {
                $decoded = json_decode($value, true);
                return is_array($decoded) ? $decoded : [];
            }

            return [];
        };

        $providerBreakdown = [];
        $formatBreakdown = [];
        $toolBreakdown = [];
        $titleInsights = [];
        $trackedTitleCount = 0;
        $cloudTitleCount = 0;
        $edizonTitleCount = 0;

        foreach ($filesByTitleId as $titleId => $rows) {
            $providers = [];
            $formats = [];
            $tools = [];
            $profiles = [];
            $slots = [];
            $cloudFiles = 0;
            $trackedFiles = 0;
            $edizonMatches = 0;
            $olscFiles = 0;   // backups do cloud save NATIVO (NSO) neste título

            foreach ($rows as $row) {
                if (strtolower((string) ($row->save_format ?? '')) === \App\Models\Save::FORMAT_OLSC) {
                    $olscFiles++;
                }
                $provider = strtolower(trim((string)($row->storage_provider ?: 'local')));
                if ($provider === '') {
                    $provider = 'local';
                }
                $providers[$provider] = true;
                $providerBreakdown[$provider] = ($providerBreakdown[$provider] ?? 0) + 1;

                $format = strtolower(trim((string)($row->parsed_format ?? 'unknown')));
                if ($format === '') {
                    $format = 'unknown';
                }
                $formats[$format] = true;
                $formatBreakdown[$format] = ($formatBreakdown[$format] ?? 0) + 1;

                foreach ($decodeArray($row->parsed_tools ?? null) as $tool) {
                    $tool = strtolower(trim((string)$tool));
                    if ($tool === '') {
                        continue;
                    }
                    $tools[$tool] = true;
                    $toolBreakdown[$tool] = ($toolBreakdown[$tool] ?? 0) + 1;
                }

                foreach ($decodeArray($row->parsed_profiles ?? null) as $profile) {
                    $profile = trim((string)$profile);
                    if ($profile !== '') {
                        $profiles[$profile] = true;
                    }
                }

                $slotName = trim((string)($row->slot_name ?? ''));
                $slots[$slotName !== '' ? $slotName : 'unknown'] = true;

                if (!empty($row->gdrive_file_id)) {
                    $cloudFiles++;
                }
                if ($row->progress_percent !== null) {
                    $trackedFiles++;
                }

                $stats = $decodeArray($row->parsed_stats ?? null);
                $edizon = isset($stats['edizon']) && is_array($stats['edizon']) ? $stats['edizon'] : [];
                if (!empty($edizon['match'])) {
                    $edizonMatches++;
                }
            }

            if ($trackedFiles > 0) {
                $trackedTitleCount++;
            }
            if ($cloudFiles > 0) {
                $cloudTitleCount++;
            }
            if ($edizonMatches > 0 || isset($tools['edizon'])) {
                $edizonTitleCount++;
            }

            $latestRow = $rows->sortByDesc(function ($row) {
                return strtotime((string)($row->updated_at ?? $row->created_at ?? 'now')) ?: 0;
            })->first();
            $latestStats = $decodeArray($latestRow->parsed_stats ?? null);
            $latestNpshop = isset($latestStats['npshop']) && is_array($latestStats['npshop']) ? $latestStats['npshop'] : [];
            $latestInsights = isset($latestNpshop['insights']) && is_array($latestNpshop['insights']) ? $latestNpshop['insights'] : [];

            $titleInsights[(string)$titleId] = [
                'providers' => array_values(array_keys($providers)),
                'formats' => array_values(array_keys($formats)),
                'tools' => array_values(array_keys($tools)),
                'profiles' => array_values(array_keys($profiles)),
                'slots_count' => count($slots),
                'cloud_files_count' => $cloudFiles,
                'tracked_files_count' => $trackedFiles,
                'edizon_matches_count' => $edizonMatches,
                'olsc_files_count' => $olscFiles,   // >0 => selo "NSO" no card (cloud save nativo)
                'latest_slot_name' => $latestRow ? trim((string)($latestRow->slot_name ?? '')) : null,
                'summary_text' => (string)($latestInsights['summary_text'] ?? ''),
                'highlights' => is_array($latestInsights['highlights'] ?? null) ? array_values($latestInsights['highlights']) : [],
                'warnings' => is_array($latestInsights['warnings'] ?? null) ? array_values($latestInsights['warnings']) : [],
                'npshop' => $latestNpshop,
            ];
        }

        arsort($providerBreakdown);
        arsort($formatBreakdown);
        arsort($toolBreakdown);

        $overview = [
            'titles_count' => $items->count(),
            'files_count' => $allFiles->count(),
            'total_size_bytes' => (int)$allFiles->sum(fn($row) => (int)($row->size_bytes ?? 0)),
            'tracked_files_count' => $allFiles->filter(fn($row) => $row->progress_percent !== null)->count(),
            'tracked_titles_count' => $trackedTitleCount,
            'cloud_files_count' => $allFiles->filter(fn($row) => !empty($row->gdrive_file_id))->count(),
            'cloud_titles_count' => $cloudTitleCount,
            'edizon_titles_count' => $edizonTitleCount,
            // cloud save NATIVO (NSO): backups que o próprio console subiu (relay do MITM -> nosso B2)
            'olsc_files_count' => $allFiles->filter(fn($row) => strtolower((string) ($row->save_format ?? '')) === \App\Models\Save::FORMAT_OLSC)->count(),
            'olsc_titles_count' => collect($titleInsights)->filter(fn($i) => ($i['olsc_files_count'] ?? 0) > 0)->count(),
            'latest_sync_at' => optional($allFiles->sortByDesc(function ($row) {
                return strtotime((string)($row->updated_at ?? $row->created_at ?? 'now')) ?: 0;
            })->first())->updated_at,
            'provider_breakdown' => $providerBreakdown,
            'format_breakdown' => $formatBreakdown,
            'tool_breakdown' => $toolBreakdown,
        ];

        $verificationItems = SaveVerificationItem::where('user_id', $userId)
            ->whereNull('dismissed_at')
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return view('save.index', [
            'items' => $items,
            'filesByTitleId' => $filesByTitleId,
            'verificationItems' => $verificationItems,
            'overview' => $overview,
            'titleInsights' => $titleInsights,
            'slotProfilesByDevice' => $slotProfilesByDevice,
            'slotProfilesGlobal' => $slotProfilesGlobal,
        ]);
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'zip' => 'required|file|mimes:zip|max:102400', // 100MB, ajuste
            'title_id' => 'required|string|max:32',
            'game_name' => 'required|string|max:255',
            'slot_name' => 'required|string|max:255',
            'sha256' => 'required|string|size:64',
        ]);

        $file = $data['zip'];
        // (Opcional) recomputar sha256 no servidor para checar integridade:
        $serverHash = hash_file('sha256', $file->getRealPath());
        if (!hash_equals(strtolower($data['sha256']), strtolower($serverHash))) {
            return response()->json(['ok' => false, 'error' => 'checksum_mismatch'], 422);
        }

        $user = $r->user();
        $provider = strtolower((string)($user->save_storage_provider ?? 'google'));
        $provider = $provider === 'onedrive' ? 'onedrive' : 'google';
        $filename = (string)($file->getClientOriginalName() ?: ((string)Str::uuid() . '.zip'));
        $timestamp = now()->format('Ymd_His');
        $titleId = strtoupper((string)$data['title_id']);
        $path = 'users/' . $user->id . '/' . $titleId . '/' . $timestamp . '/' . $filename;
        $pathParts = ['NPShop', 'Saves', 'users', (string)$user->id, $titleId, $timestamp];
        $bytes = file_get_contents($file->getRealPath()) ?: '';

        if ($provider === 'google' && empty($user->google_token)) {
            return response()->json(['ok' => false, 'error' => 'google_not_connected'], 422);
        }
        if ($provider === 'onedrive' && empty($user->onedrive_token)) {
            return response()->json(['ok' => false, 'error' => 'onedrive_not_connected'], 422);
        }
        if ($bytes === '') {
            return response()->json(['ok' => false, 'error' => 'invalid_upload_bytes'], 422);
        }

        $cloudFileId = null;
        $cloudPath = null;
        try {
            if ($provider === 'onedrive') {
                $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
                $info = $onedriveCtl->onedriveUploadBytesForUser($user->id, $bytes, $filename, $pathParts);
                $cloudFileId = (string)($info['id'] ?? '');
                $cloudPath = (string)($info['path'] ?? implode('/', [...$pathParts, $filename]));
            } else {
                $gctl = app(\App\Http\Controllers\GoogleDriveController::class);
                $info = $gctl->driveUploadBytesForUser($user->id, $bytes, $filename, 'application/zip', $pathParts);
                $cloudFileId = (string)($info['id'] ?? '');
                $cloudPath = implode('/', [...$pathParts, $filename]);
            }
        } catch (\Throwable $e) {
            Log::warning('save.store cloud upload failed', [
                'user_id' => $user->id,
                'provider' => $provider,
                'err' => $e->getMessage(),
            ]);
        }

        if ($cloudFileId === '') {
            return response()->json([
                'ok' => false,
                'error' => 'cloud_upload_required',
                'provider' => $provider,
            ], 503);
        }

        $id = (string)Str::uuid();
        $save = Save::create([
            'id' => $id,
            'user_id' => $user->id,
            'title_id' => $titleId,
            'game_name' => $data['game_name'],
            'slot_name' => $data['slot_name'],
            'size_bytes' => $file->getSize(),
            'sha256' => $serverHash,
            'path' => $path,
            'gdrive_file_id' => $cloudFileId,
            'gdrive_path' => $cloudPath,
            'storage_provider' => $provider,
            'content_type' => 'application/zip',
        ]);

        app(SaveRetentionSanitizerService::class)->sanitizeForUserTitle($user, $titleId);

        return response()->json(['ok' => true, 'id' => $save->id]);
    }

    public function create()
    {
        return redirect()
            ->route('save.index')
            ->with('info', 'Envie saves pelo console ou pelo upload inteligente.');
    }

    public function show(Request $req, string $save, \App\Services\Saves\SaveAchievementAggregator $aggregator)
    {
        $titleId = $save;
        $userId = \Auth::user()->id;
        $gdHasCoverUrl = Schema::hasColumn('gamedata', 'cover_url');
        $gdHasImage = Schema::hasColumn('gamedata', 'image');
        $gdHasName = Schema::hasColumn('gamedata', 'name');
        $rmHasCoverUrl = Schema::hasColumn('retro_game_metadata', 'cover_url');
        $rmHasNormalizedName = Schema::hasColumn('retro_game_metadata', 'normalized_name');
        $rmHasConsoleName = Schema::hasColumn('retro_game_metadata', 'console_name');

        $gdNameExpr = $gdHasName ? 'gd.name' : 'NULL';
        $rmNameExpr = $rmHasNormalizedName ? 'rm.normalized_name' : 'NULL';
        $rmConsoleExpr = $rmHasConsoleName ? 'rm.console_name' : 'NULL';
        $gdImageExpr = $gdHasImage ? 'gd.image' : 'NULL';
        $gdCoverExpr = $gdHasCoverUrl ? 'gd.cover_url' : 'NULL';
        $rmCoverExpr = $rmHasCoverUrl ? 'rm.cover_url' : 'NULL';

        $files = Save::query()
            ->where('user_id', $userId)
            ->where('title_id', strtoupper($titleId))
            ->orderByDesc('updated_at')
            ->paginate(50);

        $summary = [
            'files_count' => $files->total(),
            'total_size_bytes' => (int) Save::query()
                ->where('user_id', $userId)
                ->where('title_id', strtoupper($titleId))
                ->sum('size_bytes'),
            'tracked_files_count' => Save::query()
                ->where('user_id', $userId)
                ->where('title_id', strtoupper($titleId))
                ->whereNotNull('progress_percent')
                ->count(),
            'cloud_files_count' => Save::query()
                ->where('user_id', $userId)
                ->where('title_id', strtoupper($titleId))
                ->whereNotNull('gdrive_file_id')
                ->count(),
        ];

        $game = \DB::table('games as g')
            ->leftJoin('gamedata as gd', 'gd.titleid', '=', 'g.titleid')
            ->leftJoin('retro_game_metadata as rm', 'rm.titleid', '=', 'g.titleid')
            ->where('g.titleid', strtoupper($titleId))
            ->orderByDesc('g.id')
            ->selectRaw('
                g.*,
                COALESCE(g.title, ' . $gdNameExpr . ', ' . $rmNameExpr . ') as resolved_title,
                COALESCE(g.console, ' . $rmConsoleExpr . ', "Switch") as resolved_console,
                COALESCE(g.image, ' . $gdImageExpr . ', ' . $gdCoverExpr . ', ' . $rmCoverExpr . ') as resolved_image,
                COALESCE(g.banner, ' . $gdCoverExpr . ', ' . $rmCoverExpr . ', g.image, ' . $gdImageExpr . ') as resolved_banner
            ')
            ->first();

        if (!$game) {
            $meta = \DB::table('gamedata as gd')
                ->leftJoin('retro_game_metadata as rm', 'rm.titleid', '=', 'gd.titleid')
                ->where('gd.titleid', strtoupper($titleId))
                ->selectRaw('
                    gd.titleid,
                    COALESCE(' . $gdNameExpr . ', ' . $rmNameExpr . ') as resolved_title,
                    COALESCE(' . $rmConsoleExpr . ', "Switch") as resolved_console,
                    COALESCE(' . $gdImageExpr . ', ' . $gdCoverExpr . ', ' . $rmCoverExpr . ') as resolved_image,
                    COALESCE(' . $gdCoverExpr . ', ' . $rmCoverExpr . ', ' . $gdImageExpr . ') as resolved_banner
                ')
                ->first();

            if ($meta) {
                $game = (object) [
                    'titleid' => (string) $meta->titleid,
                    'title' => (string) ($meta->resolved_title ?? strtoupper($titleId)),
                    'name' => (string) ($meta->resolved_title ?? strtoupper($titleId)),
                    'console' => (string) ($meta->resolved_console ?? 'Switch'),
                    'image' => (string) ($meta->resolved_image ?? ''),
                    'banner' => (string) ($meta->resolved_banner ?? ''),
                ];
            } else {
                $game = (object) [
                    'titleid' => strtoupper($titleId),
                    'title' => strtoupper($titleId),
                    'name' => strtoupper($titleId),
                    'console' => 'Switch',
                    'image' => '',
                    'banner' => '',
                ];
            }
        } else {
            $game->title = (string) ($game->resolved_title ?? $game->title ?? strtoupper($titleId));
            $game->name = (string) ($game->resolved_title ?? $game->name ?? $game->title ?? strtoupper($titleId));
            $game->console = (string) ($game->resolved_console ?? $game->console ?? 'Switch');
            $game->image = (string) ($game->resolved_image ?? $game->image ?? '');
            $game->banner = (string) ($game->resolved_banner ?? $game->banner ?? '');
        }

        $assets = nps_resolve_game_assets(
            titleId: strtoupper($titleId),
            console: (string) ($game->console ?? 'Switch'),
            image: (string) ($game->image ?? ''),
            banner: (string) ($game->banner ?? '')
        );
        $icon = $assets['image'];
        $banner = $assets['banner'];

        // Conquistas derivadas: avalia sobre todos os saves do título (não só a página).
        $allTitleSaves = Save::query()
            ->where('user_id', $userId)
            ->where('title_id', strtoupper($titleId))
            ->get();
        $achievements = $aggregator->forTitle($allTitleSaves);

        return view('save.view', compact('files', 'game', 'icon', 'banner', 'titleId', 'summary', 'achievements'));
    }

    public function profile(\App\Services\Saves\SaveAchievementAggregator $aggregator)
    {
        $user = \Auth::user();
        $rollup = $aggregator->forUser((int) $user->id);

        // Resolve ícones para a vitrine de títulos.
        $titleIds = array_keys($rollup['titles']);
        $assetsByTitle = [];
        if (!empty($titleIds)) {
            $gdHasImage = Schema::hasColumn('gamedata', 'image');
            $gdHasName = Schema::hasColumn('gamedata', 'name');
            $rows = \DB::table('games as g')
                ->leftJoin('gamedata as gd', 'gd.titleid', '=', 'g.titleid')
                ->whereIn('g.titleid', $titleIds)
                ->selectRaw('g.titleid, COALESCE(g.title, ' . ($gdHasName ? 'gd.name' : 'NULL') . ') as title, COALESCE(g.image, ' . ($gdHasImage ? 'gd.image' : 'NULL') . ') as image, g.console')
                ->get()
                ->keyBy(fn ($r) => strtoupper((string) $r->titleid));

            foreach ($titleIds as $tid) {
                $row = $rows->get($tid);
                $assets = nps_resolve_game_assets(
                    titleId: $tid,
                    console: (string) ($row->console ?? 'Switch'),
                    image: (string) ($row->image ?? ''),
                    banner: ''
                );
                $assetsByTitle[$tid] = [
                    'icon' => $assets['image'],
                    'title' => trim((string) ($row->title ?? '')) ?: ($rollup['titles'][$tid]['game_name'] ?? $tid),
                ];
            }
        }

        return view('save.profile', [
            'rollup' => $rollup,
            'assetsByTitle' => $assetsByTitle,
            'profileUser' => $user,
        ]);
    }

    public function edit(string $save)
    {
        return redirect()->route('save.show', ['save' => $save]);
    }

    public function update(Request $request, string $save)
    {
        return redirect()
            ->route('save.show', ['save' => $save])
            ->with('error', 'A edição manual de save não está disponível nesta versão.');
    }


    public function download(Request $r, string $id)
    {
        $save = Save::where('id', $id)->where('user_id', $r->user()->id)->firstOrFail();
        $downloadName = ($save->slot_name ?: 'backup') . '.zip';

        if ($cloud = $this->resolveCloudDownload($save, $r->user())) {
            return response()->streamDownload(
                function () use ($cloud) {
                    fpassthru($cloud['stream']);
                    if (is_resource($cloud['stream'])) {
                        fclose($cloud['stream']);
                    }
                },
                $downloadName,
                [
                    'Content-Type' => 'application/zip',
                    'Content-Length' => (string)$cloud['size'],
                    'Content-Encoding' => 'identity',
                    'Accept-Ranges' => 'none',
                    'X-NPShop-Source' => $cloud['source'],
                ]
            );
        }

        if ($local = $this->resolveLocalDownload($save->path)) {
            return Storage::disk($local['disk'])->download($local['path'], $downloadName);
        }

        if ($fallback = $this->findLatestLocalBackup($save)) {
            Log::warning('Save download path missing; serving latest local candidate', [
                'save_id' => $save->id,
                'expected_path' => $save->path,
                'fallback_path' => str_replace(base_path(), '', $fallback),
            ]);

            return response()->download($fallback, $downloadName);
        }

        $options = $this->discoverDownloadOptions($save, $r->user());
        $pick = (string)$r->query('pick', '');

        if ($pick !== '') {
            foreach ($options as $opt) {
                if (($opt['key'] ?? '') !== $pick) {
                    continue;
                }
                return $this->streamDownloadOption($opt, $r->user(), $downloadName);
            }
        }

        if (!empty($options)) {
            if ($r->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'error' => 'multiple_options',
                    'save_id' => $save->id,
                    'options' => $options,
                ], 409);
            }

            return view('save.download_options', [
                'save' => $save,
                'downloadName' => $downloadName,
                'options' => $options,
            ]);
        }

        Log::warning('Save download failed; no local file found', [
            'save_id' => $save->id,
            'expected_path' => $save->path,
            'storage_provider' => $save->storage_provider,
            'has_cloud_file_id' => !empty($save->gdrive_file_id),
        ]);

        return response()->json(['ok' => false, 'error' => 'not_found'], 404);
    }

    protected function discoverDownloadOptions(Save $save, $user): array
    {
        $rows = Save::where('user_id', $save->user_id)
            ->where('title_id', $save->title_id)
            ->where('slot_name', $save->slot_name)
            ->orderByDesc('created_at')
            ->limit(80)
            ->get();

        $out = [];
        $seen = [];

        foreach ($rows as $row) {
            if ($local = $this->resolveLocalDownload($row->path)) {
                $key = 'local:' . $local['disk'] . ':' . $local['path'];
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $out[] = [
                        'key' => $key,
                        'source' => 'local',
                        'provider' => $local['disk'],
                        'path' => $local['path'],
                        'size' => (int)($row->size_bytes ?? 0),
                        'created_at' => (string)$row->created_at,
                        'label' => 'Local: ' . basename((string)$local['path']),
                    ];
                }
            }

            $fileId = trim((string)$row->gdrive_file_id);
            if ($fileId === '') {
                continue;
            }

            $provider = strtolower((string)($row->storage_provider ?: $user->save_storage_provider ?: 'google'));
            $providers = $provider === 'onedrive' ? ['onedrive', 'google'] : ['google', 'onedrive'];

            foreach ($providers as $try) {
                $exists = false;
                $size = (int)($row->size_bytes ?? 0);

                try {
                    if ($try === 'onedrive') {
                        $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
                        $exists = $onedriveCtl->onedriveFileExists($user->id, $fileId);
                        if ($exists) {
                            $size = (int)$onedriveCtl->getOnedriveFileSize($user->id, $fileId);
                        }
                    } else {
                        $gProvider = app(\App\Services\Storage\GoogleDriveProvider::class);
                        $exists = $gProvider->fileExists($user, $fileId);
                        if ($exists) {
                            $meta = $gProvider->getFileMeta($user, $fileId);
                            $size = (int)($meta->size ?? $size);
                        }
                    }
                } catch (\Throwable $e) {
                    $exists = false;
                }

                if (!$exists) {
                    continue;
                }

                $key = 'cloud:' . $try . ':' . $fileId;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                $out[] = [
                    'key' => $key,
                    'source' => 'cloud',
                    'provider' => $try,
                    'file_id' => $fileId,
                    'path' => (string)($row->gdrive_path ?? ''),
                    'size' => $size,
                    'created_at' => (string)$row->created_at,
                    'label' => strtoupper($try) . ': ' . substr($fileId, 0, 12) . '...',
                ];
                break;
            }
        }

        usort($out, function ($a, $b) {
            return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        });

        return $out;
    }

    protected function streamDownloadOption(array $opt, $user, string $downloadName)
    {
        $source = (string)($opt['source'] ?? '');
        $provider = (string)($opt['provider'] ?? '');

        if ($source === 'local') {
            $path = (string)($opt['path'] ?? '');
            $disk = $provider !== '' ? $provider : 'saves';
            if ($path !== '' && Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->download($path, $downloadName);
            }
            return response()->json(['ok' => false, 'error' => 'option_not_available'], 404);
        }

        $fileId = (string)($opt['file_id'] ?? '');
        if ($fileId === '') {
            return response()->json(['ok' => false, 'error' => 'option_invalid'], 422);
        }

        if ($provider === 'onedrive') {
            $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
            if (!$onedriveCtl->onedriveFileExists($user->id, $fileId)) {
                return response()->json(['ok' => false, 'error' => 'option_not_available'], 404);
            }
            $stream = $onedriveCtl->getOnedriveFileStream($user->id, $fileId);
            $size = (int)$onedriveCtl->getOnedriveFileSize($user->id, $fileId);
            if (!$stream || $size <= 0) {
                return response()->json(['ok' => false, 'error' => 'stream_open_failed'], 500);
            }
            return response()->streamDownload(
                function () use ($stream) {
                    fpassthru($stream);
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                },
                $downloadName,
                [
                    'Content-Type' => 'application/zip',
                    'Content-Length' => (string)$size,
                    'Content-Encoding' => 'identity',
                    'Accept-Ranges' => 'none',
                    'X-NPShop-Source' => 'onedrive',
                ]
            );
        }

        $gProvider = app(\App\Services\Storage\GoogleDriveProvider::class);
        if (!$gProvider->fileExists($user, $fileId)) {
            return response()->json(['ok' => false, 'error' => 'option_not_available'], 404);
        }
        $stream = $gProvider->getFileStream($user, $fileId);
        $meta = $gProvider->getFileMeta($user, $fileId);
        $size = (int)($meta->size ?? 0);
        if (!$stream || $size <= 0) {
            return response()->json(['ok' => false, 'error' => 'stream_open_failed'], 500);
        }

        return response()->streamDownload(
            function () use ($stream) {
                fpassthru($stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
            },
            $downloadName,
            [
                'Content-Type' => 'application/zip',
                'Content-Length' => (string)$size,
                'Content-Encoding' => 'identity',
                'Accept-Ranges' => 'none',
                'X-NPShop-Source' => 'google',
            ]
        );
    }

    protected function resolveLocalDownload(?string $rawPath): ?array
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

        $candidateDisks = array_values(array_unique(array_filter([
            'saves',
            config('filesystems.default', 'local'),
            'local',
        ])));

        foreach ($candidateDisks as $diskName) {
            foreach ($variants as $variant) {
                if (Storage::disk($diskName)->exists($variant)) {
                    return ['disk' => $diskName, 'path' => $variant];
                }
            }
        }

        return null;
    }

    protected function resolveCloudDownload(Save $save, $user): ?array
    {
        $fileId = trim((string)$save->gdrive_file_id);
        if ($fileId === '' || !$user) {
            return null;
        }

        $preferred = strtolower((string)($save->storage_provider ?: $user->save_storage_provider ?: 'google'));
        $providers = $preferred === 'onedrive'
            ? ['onedrive', 'google']
            : ['google', 'onedrive'];

        try {
            foreach ($providers as $provider) {
                if ($provider === 'onedrive') {
                    $onedriveCtl = app(\App\Http\Controllers\OneDriveController::class);
                    if (!$onedriveCtl->onedriveFileExists($user->id, $fileId)) {
                        continue;
                    }

                    $stream = $onedriveCtl->getOnedriveFileStream($user->id, $fileId);
                    $size = (int)$onedriveCtl->getOnedriveFileSize($user->id, $fileId);

                    if (!$stream || $size <= 0) {
                        continue;
                    }

                    return [
                        'stream' => $stream,
                        'size' => $size,
                        'source' => 'onedrive',
                    ];
                }

                $gProvider = app(\App\Services\Storage\GoogleDriveProvider::class);
                if (!$gProvider->fileExists($user, $fileId)) {
                    continue;
                }

                $stream = $gProvider->getFileStream($user, $fileId);
                $meta = $gProvider->getFileMeta($user, $fileId);
                $size = (int)($meta->size ?? 0);

                if (!$stream || $size <= 0) {
                    continue;
                }

                return [
                    'stream' => $stream,
                    'size' => $size,
                    'source' => 'google',
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Cloud save download lookup failed', [
                'save_id' => $save->id,
                'preferred_provider' => $preferred,
                'error' => $e->getMessage(),
            ]);
            return null;
        }

        return null;
    }

    public function verifyCloudBackups(Request $request, SaveCloudVerificationService $service)
    {
        $user = $request->user();
        $limit = max(10, min((int)$request->input('limit', 120), 400));
        $onlyMissingCloud = $request->boolean('only_missing_cloud', true);
        $summary = $service->verifyForUserPage(
            userId: $user->id,
            page: 1,
            perPage: $limit,
            onlyMissingCloud: $onlyMissingCloud
        );

        return redirect()
            ->route('save.index')
            ->with('ok', "Verificação concluída: {$summary['checked']} analisados, {$summary['relinked']} relinkados, {$summary['discovered']} descobertos, {$summary['missing']} ausentes, {$summary['errors']} erros.");
    }

    public function verifyCloudBackupsAll(Request $request)
    {
        $user = $request->user();
        $perPage = max(50, min((int)$request->input('per_page', 150), 500));
        $jobId = (string) Str::uuid();

        if (config('queue.default') === 'sync') {
            VerifyCloudSavesJob::dispatchAfterResponse(
                jobId: $jobId,
                userId: $user->id,
                page: 1,
                perPage: $perPage,
                onlyMissingCloud: false
            );
        } else {
            VerifyCloudSavesJob::dispatch(
                jobId: $jobId,
                userId: $user->id,
                page: 1,
                perPage: $perPage,
                onlyMissingCloud: false
            )->onQueue('default');
        }

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'job_id' => $jobId,
                'message' => "Verificação completa iniciada em background (páginas de {$perPage}).",
            ]);
        }

        return redirect()
            ->route('save.index')
            ->with('ok', "Verificação completa iniciada em background (páginas de {$perPage}). A lista de rastreio será atualizada automaticamente.");
    }

    public function clearVerificationList(Request $request)
    {
        SaveVerificationItem::where('user_id', $request->user()->id)
            ->whereNull('dismissed_at')
            ->update(['dismissed_at' => now()]);

        return redirect()->route('save.index')->with('ok', 'Lista de verificação ocultada.');
    }

    /**
     * Página dedicada de confirmação de remoção de saves de um jogo (antes era modal).
     * name/size vêm do link (apenas rótulo); a contagem de arquivos e a posse são
     * revalidadas aqui e novamente no destroy.
     */
    public function confirmDestroy(Request $request, string $save)
    {
        $titleId = strtoupper(preg_replace('/[^A-F0-9]/', '', $save));
        abort_if($titleId === '', 404);

        $files = Save::where('user_id', (int) \Auth::id())
            ->where('title_id', $titleId)
            ->count();
        abort_if($files === 0, 404);

        return view('save.confirm_destroy', [
            'titleId' => $titleId,
            'name' => (string) ($request->query('name') ?: $titleId),
            'files' => $files,
            'size' => (string) ($request->query('size') ?: '—'),
        ]);
    }

    public function destroy(Request $request, string $save)
    {
        $titleId = $save;
        $titleId = strtoupper(preg_replace('/[^A-F0-9]/', '', $titleId));
        $userId = \Auth::user()->id;
        if (!$userId) {
            return redirect()->back()->with('error', 'Autenticação necessária');
        }

        // Normaliza TitleID (hex maiúsculo)
        $titleId = strtoupper(preg_replace('/[^A-F0-9]/', '', $titleId));
        if ($titleId === '') {
            return redirect()->back()->with('error', 'TitleID Inválido');
        }

        // Colete entradas deste jogo/usuário
        // Ajuste os modelos conforme seu schema:
        // - SaveFile: tabela com path/size/sha/title_id/user_id
        // - SaveGame (ou equivalente): resumo por title_id (se existir)
        $files = Save::where('user_id', $userId)
            ->where('title_id', $titleId)
            ->get(['path']);

        if ($files->isEmpty()) {
            return redirect()->back()->with('error', 'Nada para apagar');
        }

// ===== Determina diretório base seguro para exclusão =====
//
// Observação importante:
// - Layout real: saves/{consoleUID}/{titleId}/... (consoleUID != user_id)
// - Vamos extrair {consoleUID} de cada path do DB e deletar saves/{consoleUID}/{titleId}
//
// Discos possíveis (ajuste a ordem conforme seu projeto)
        $diskCandidates = ['public', 'local'];

// Normalização + coleta de consoleUIDs distintos
        $consoleUIDs = [];
        $normalizedFiles = []; // paths normalizados (sem prefixo storage/, app/, public/)
        foreach ($files as $f) {
            $p = (string)$f->path;
            $p = ltrim(str_replace('\\', '/', $p), '/');

            // remove prefixos comuns de caminho
            foreach (['storage/', 'app/', 'public/'] as $prefix) {
                if (str_starts_with($p, $prefix)) {
                    $p = substr($p, strlen($prefix));
                }
            }
            $normalizedFiles[] = $p;

            // extrai saves/{console}/{titleId}
            if (preg_match('#(^|/)saves/([^/]+)/([A-F0-9]{16})(/|$)#i', $p, $m)) {
                $console = $m[2];
                $tid     = strtoupper($m[3]);
                if ($tid === $titleId && $console !== '') {
                    $consoleUIDs[$console] = true;
                }
            }
        }

// Se não conseguimos extrair nenhum consoleUID, caímos no fallback por arquivo
        $haveConsoleDirs = !empty($consoleUIDs);

// ===== Apaga no disco + DB =====
        DB::transaction(function () use ($userId, $titleId, $diskCandidates, $haveConsoleDirs, $consoleUIDs, $normalizedFiles) {

            if ($haveConsoleDirs) {
                // Apaga por diretório: saves/{console}/{titleId}
                foreach (array_keys($consoleUIDs) as $console) {
                    $baseDir = "saves/{$console}/{$titleId}";
                    foreach ($diskCandidates as $disk) {
                        // só tenta deletar no disco se existir algo lá
                        try {
                            if (Storage::disk($disk)->exists($baseDir)) {
                                Storage::disk($disk)->deleteDirectory($baseDir);
                            }
                        } catch (\Throwable $e) {
                            // ignora e tenta o próximo disco
                        }
                    }
                }
            } else {
                // Fallback ultra-seguro: apaga arquivo a arquivo
                foreach ($normalizedFiles as $p) {
                    // só apaga se o path contiver /saves/.../{titleId}/
                    if (!preg_match('#(^|/)saves/[^/]+/' . preg_quote($titleId, '#') . '(/|$)#i', $p)) {
                        continue;
                    }
                    foreach ($diskCandidates as $disk) {
                        try {
                            if (Storage::disk($disk)->exists($p)) {
                                Storage::disk($disk)->delete($p);
                            }
                        } catch (\Throwable $e) {
                            // ignora e tenta o próximo disco
                        }
                    }
                }
                // limpeza opcional de diretórios vazios (melhor esforço)
                // tenta remover saves/{console}/{titleId} se sobrou vazio
                // (derivando consoles a partir dos próprios paths)
                foreach ($normalizedFiles as $p) {
                    if (preg_match('#(^|/)saves/([^/]+)/' . preg_quote($titleId, '#') . '(/|$)#i', $p, $m)) {
                        $console = $m[2];
                        $baseDir = "saves/{$console}/{$titleId}";
                        foreach ($diskCandidates as $disk) {
                            try {
                                if (Storage::disk($disk)->exists($baseDir)) {
                                    $remaining = Storage::disk($disk)->allFiles($baseDir);
                                    if (empty($remaining)) {
                                        Storage::disk($disk)->deleteDirectory($baseDir);
                                    }
                                }
                            } catch (\Throwable $e) {
                                // ignora
                            }
                        }
                    }
                }
            }

            // Apaga registros do banco (tabela saves)
            \App\Models\Save::where('user_id', $userId)
                ->where('title_id', $titleId)
                ->delete();

            // Se houver tabela-resumo, apague também (ajuste o Model se existir)
            if (class_exists(Save::class)) {
                Save::where('user_id', $userId)
                    ->where('title_id', $titleId)
                    ->delete();
            }
        });


        return redirect()->back()->with('success', 'Save excluído');
    }

    protected function findLatestLocalBackup(Save $save): ?string
    {
        $device = trim((string)$save->device_id);
        $title = trim((string)$save->title_id);
        $slot = trim((string)$save->slot_name);

        if ($device === '' || $title === '' || $slot === '') {
            return null;
        }

        $patterns = [
            storage_path("saves/*/{$title}/{$slot}"),
            storage_path("app/saves/*/{$title}/{$slot}"),
        ];

        $candidates = [];

        foreach ($patterns as $pattern) {
            foreach (glob($pattern, GLOB_ONLYDIR | GLOB_NOSORT) ?: [] as $baseDir) {
                foreach (glob($baseDir . '/*', GLOB_ONLYDIR | GLOB_NOSORT) ?: [] as $subdir) {
                    foreach (glob($subdir . '/*.zip') ?: [] as $file) {
                        if (is_file($file)) {
                            $candidates[$file] = filemtime($file);
                        }
                    }
                }

                foreach (glob($baseDir . '/*.zip') ?: [] as $file) {
                    if (is_file($file)) {
                        $candidates[$file] = filemtime($file);
                    }
                }
            }
        }

        if (empty($candidates)) {
            return null;
        }

        arsort($candidates);
        return key($candidates);
    }

    /**
     * Retorna o prefixo de diretório comum mais longo (normalizado, estilo Storage).
     * Ex.: ['saves/1/AAAA/file1','saves/1/AAAA/file2'] -> 'saves/1/AAAA'
     */
    private function longestCommonDirPrefix(array $paths): ?string
    {
        $norm = array_map(function ($p) {
            $p = ltrim(str_replace('\\', '/', (string)$p), '/');
            return explode('/', $p);
        }, $paths);

        if (empty($norm)) return null;

        $prefix = [];
        $minLen = min(array_map('count', $norm));
        for ($i = 0; $i < $minLen; $i++) {
            $seg = $norm[0][$i] ?? null;
            if ($seg === null) break;
            foreach ($norm as $parts) {
                if (($parts[$i] ?? null) !== $seg) {
                    $seg = null;
                    break 2;
                }
            }
            if ($seg !== null) $prefix[] = $seg;
        }
        return $prefix ? implode('/', $prefix) : null;
    }
}
