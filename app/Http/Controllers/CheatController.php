<?php

namespace App\Http\Controllers;

use App\Models\Cheat;
use App\Models\CheatValidation;
use App\Models\Game;
use App\Models\TitledbEntry;
use App\Services\CheatTextSanitizer;
use App\Services\SwitchCheatResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ZipArchive;

class CheatController extends Controller
{
    public function __construct(private readonly CheatTextSanitizer $cheatTextSanitizer)
    {
    }

    public function publicIndex(Request $request)
    {
        $term = trim($request->query('q', ''));
        $category = $request->query('category');

        $baseQuery = Cheat::public()
            ->when($term !== '', function (Builder $query) use ($term) {
                $like = '%' . $term . '%';
                $query->where(function (Builder $sub) use ($like) {
                    $sub->where('title', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('pid', 'like', $like)
                        ->orWhere('titleid', 'like', $like)
                        ->orWhere('category', 'like', $like);
                });
            })
            ->when($category, fn (Builder $query) => $query->where('category', $category));

        $cheatsTotal = (clone $baseQuery)->count();

        $groupPaginator = (clone $baseQuery)
            ->selectRaw("
                COALESCE(NULLIF(cheats.titleid, ''), 'unknown') as group_titleid,
                MAX(cheats.created_at) as last_at,
                COALESCE(
                    MIN(NULLIF(LOWER(cheats.title), '')),
                    MAX(COALESCE(NULLIF(cheats.titleid, ''), 'unknown'))
                ) as sort_label
            ")
            ->groupBy('group_titleid')
            ->orderBy('sort_label')
            ->orderBy('group_titleid')
            ->paginate(24)
            ->withQueryString();

        $groupTitleIds = collect($groupPaginator->items())
            ->pluck('group_titleid')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();

        $pageCheats = Cheat::public()
            ->with(['creator', 'builds.build', 'validations'])
            ->when(!empty($groupTitleIds), function (Builder $query) use ($groupTitleIds) {
                $query->where(function (Builder $sub) use ($groupTitleIds) {
                    foreach ($groupTitleIds as $titleId) {
                        if ($titleId === 'unknown') {
                            $sub->orWhereNull('titleid')
                                ->orWhere('titleid', '')
                                ->orWhere('titleid', 'unknown');
                        } else {
                            $sub->orWhere('titleid', $titleId);
                        }
                    }
                });
            })
            ->get();

        $groupedGames = $this->groupGames($pageCheats)->keyBy('titleId');
        $gameGroups = collect($groupTitleIds)
            ->map(fn ($titleId) => $groupedGames->get($titleId))
            ->filter()
            ->values();

        $categories = Cheat::public()
            ->pluck('category')
            ->filter()
            ->unique()
            ->values();

        $featured = Cheat::public()
            ->withCount('validations')
            ->orderByDesc('validations_count')
            ->limit(4)
            ->get();

        return view('cheats.public', [
            'cheats' => $groupPaginator,
            'cheatsTotal' => $cheatsTotal,
            'categories' => $categories,
            'selectedCategory' => $category,
            'searchTerm' => $term,
            'featured' => $featured,
            'gameGroups' => $gameGroups,
        ]);
    }

    public function manage(Request $request)
    {
        $term = trim($request->query('q', ''));
        $titleIdFilter = strtoupper(trim((string) $request->query('titleid', '')));
        if ($titleIdFilter !== '' && !preg_match('/^[A-F0-9]{16}$/', $titleIdFilter)) {
            $titleIdFilter = '';
        }
        $quickFilter = trim((string) $request->query('quick', ''));
        $baseQuery = Cheat::query()
            ->when($term !== '', fn (Builder $query) => $query->where(function (Builder $sub) use ($term) {
                $like = '%' . $term . '%';
                $sub->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('titleid', 'like', $like)
                    ->orWhere('pid', 'like', $like)
                    ->orWhere('category', 'like', $like)
                    ->orWhere('metadata->game_title', 'like', $like)
                    ->orWhere('metadata->game_platform', 'like', $like)
                    ->orWhereHas('builds', function (Builder $buildQuery) use ($like) {
                        $buildQuery->where('build_label', 'like', $like)
                            ->orWhere('compatibility_notes', 'like', $like);
                    });
            }))
            ->when($quickFilter === 'trusted', function (Builder $query) {
                $query->whereHas('validations', function (Builder $validationQuery) {
                    $validationQuery->where('result', 'works');
                });
            })
            ->when($quickFilter === 'unverified', function (Builder $query) {
                $query->whereDoesntHave('validations');
            })
            ->when($quickFilter === 'builds', function (Builder $query) {
                $query->whereHas('builds', function (Builder $buildQuery) {
                    $buildQuery->whereNotNull('build_label')
                        ->where('build_label', '!=', '');
                });
            })
            ->when($titleIdFilter !== '', fn (Builder $query) => $query->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleIdFilter]));
        $letters = array_merge(['#'], range('A', 'Z'));
        $letterRequest = (string) $request->query('letter', '');
        $activeLetter = strtoupper(substr($letterRequest, 0, 1));
        if (!in_array($activeLetter, $letters, true)) {
            $activeLetter = null;
        }
        if ($activeLetter) {
            $base = "LEFT(COALESCE(NULLIF(title, ''), ' '), 1)";
            if ($activeLetter === '#') {
                $baseQuery->whereRaw("($base = '' OR $base REGEXP '^[^A-Za-z]')");
            } else {
                $baseQuery->whereRaw("UPPER($base) = ?", [$activeLetter]);
            }
        }

        $cheatsTotal = (clone $baseQuery)->count();

        $groupPaginator = (clone $baseQuery)
            ->selectRaw("
                COALESCE(NULLIF(cheats.titleid, ''), 'unknown') as group_titleid,
                MAX(cheats.created_at) as last_at,
                COALESCE(
                    MIN(NULLIF(LOWER(cheats.title), '')),
                    MAX(COALESCE(NULLIF(cheats.titleid, ''), 'unknown'))
                ) as sort_label
            ")
            ->groupBy('group_titleid')
            ->orderBy('sort_label')
            ->orderBy('group_titleid')
            ->paginate(24)
            ->withQueryString();

        $groupTitleIds = collect($groupPaginator->items())
            ->pluck('group_titleid')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();

        $pageCheats = Cheat::with(['creator', 'validations.user', 'builds.build'])
            ->when(!empty($groupTitleIds), function (Builder $query) use ($groupTitleIds) {
                $query->where(function (Builder $sub) use ($groupTitleIds) {
                    foreach ($groupTitleIds as $titleId) {
                        if ($titleId === 'unknown') {
                            $sub->orWhereNull('titleid')
                                ->orWhere('titleid', '')
                                ->orWhere('titleid', 'unknown');
                        } else {
                            $sub->orWhere('titleid', $titleId);
                        }
                    }
                });
            })
            ->orderByDesc('created_at')
            ->get();

        $groupedGames = $this->groupGames($pageCheats)->keyBy('titleId');
        $gameGroups = collect($groupTitleIds)
            ->map(fn ($titleId) => $groupedGames->get($titleId))
            ->filter()
            ->values();

        $summary = CheatValidation::select('result', DB::raw('count(*) as total'))
            ->groupBy('result')
            ->pluck('total', 'result')
            ->all();

        return view('cheats.manage', [
            'cheats' => $groupPaginator,
            'cheatsTotal' => $cheatsTotal,
            'validationSummary' => $summary,
            'term' => $term,
            'titleIdFilter' => $titleIdFilter,
            'letters' => $letters,
            'activeLetter' => $activeLetter,
            'quickFilter' => in_array($quickFilter, ['trusted', 'unverified', 'builds'], true) ? $quickFilter : null,
            'gameGroups' => $gameGroups,
        ]);
    }

    public function detail(Request $request, string $titleid)
    {
        $titleid = trim($titleid);

        // Só mostramos o formulário de validação no contexto de gestão e para
        // usuários autenticados (mesma regra do include em cheats.manage).
        $showValidationForm = $request->boolean('manage') && Auth::check();

        $query = Cheat::with(['creator', 'validations.user', 'builds.build']);

        // Fora do contexto de gestão autenticado, expõe apenas cheats públicos
        // (idêntico ao que o catálogo público carregava para o modal).
        if (!$showValidationForm) {
            $query->public();
        }

        $query->where(function (Builder $sub) use ($titleid) {
            if (strtolower($titleid) === 'unknown' || $titleid === '') {
                $sub->whereNull('titleid')
                    ->orWhere('titleid', '')
                    ->orWhere('titleid', 'unknown');
            } else {
                $sub->whereRaw('UPPER(TRIM(titleid)) = ?', [strtoupper($titleid)]);
            }
        });

        $cheats = $query->orderByDesc('created_at')->get();

        abort_if($cheats->isEmpty(), 404);

        $group = $this->groupGames($cheats)->first();

        abort_if($group === null, 404);

        return view('cheats.detail', [
            'group' => $group,
            'showValidationForm' => $showValidationForm,
        ]);
    }

    public function create()
    {
        return view('cheats.create');
    }

    public function store(Request $request, SwitchCheatResolver $resolver)
    {
        $startedAt = microtime(true);
        $data = $request->validate([
            'title' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:2000',
            'code_snippet' => 'nullable|string|min:5',
            'cheats_file' => 'nullable|file|mimetypes:text/plain,text/x-asm,text/x-c,text/x-c++src,application/octet-stream,application/zip,application/x-zip-compressed|max:8192',
            'category' => 'nullable|string|max:80',
            'titleid' => 'nullable|string|max:80',
            'pid' => 'nullable|string|max:80',
            'visibility' => 'required|in:public,private',
            'build_label' => 'nullable|string|max:120',
            'compat_notes' => 'nullable|string|max:800',
            'game_title' => 'nullable|string|max:120',
            'game_platform' => 'nullable|string|max:60',
        ]);

        $uploadedFile = $request->file('cheats_file');
        $rawSnippet = trim((string) ($data['code_snippet'] ?? ''));
        $uploadedExtension = strtolower((string) $uploadedFile?->getClientOriginalExtension());
        $rawFileContents = ($uploadedFile && $uploadedExtension !== 'zip')
            ? trim((string) file_get_contents($uploadedFile->getRealPath()))
            : '';

        if ($rawSnippet === '' && $rawFileContents === '') {
            if (!$uploadedFile || $uploadedExtension !== 'zip') {
                return back()
                    ->withErrors(['code_snippet' => 'Informe o código do cheat ou envie um arquivo .txt/.zip.'])
                    ->withInput();
            }
        }

        $metadata = $this->buildMetadata($request);
        $filename = $uploadedFile?->getClientOriginalName();
        if ($filename) {
            $metadata['uploaded_filename'] = $filename;
        }

        $defaultPid = trim((string) ($data['pid'] ?? ''));
        if ($defaultPid === '' && $filename) {
            $basename = strtoupper(pathinfo($filename, PATHINFO_FILENAME));
            if (preg_match('/^[A-F0-9]{16}$/', $basename)) {
                $defaultPid = $basename;
            }
        }

        if ($uploadedFile && $uploadedExtension === 'zip') {
            $entries = $this->parseCheatArchive($uploadedFile->getRealPath(), trim((string) $data['title']));
        } else {
            $entries = $this->parseCheatEntries(
                $rawFileContents !== '' ? $rawFileContents : $rawSnippet,
                trim((string) $data['title']),
                $uploadedFile !== null
            );
        }

        if (empty($entries)) {
            return back()
                ->withErrors(['cheats_file' => 'Não foi possível identificar cheats válidos no conteúdo enviado.'])
                ->withInput();
        }
        if (count($entries) > 1200) {
            return back()
                ->withErrors(['cheats_file' => 'Arquivo com muitos blocos de cheat. Divida em partes menores (máx. 1200 entradas por envio).'])
                ->withInput();
        }

        $titleId = nps_normalize_titleid((string) ($data['titleid'] ?? ''));
        $entryTitleIds = collect($entries)
            ->pluck('titleid')
            ->filter()
            ->map(fn ($id) => nps_normalize_titleid((string) $id))
            ->filter()
            ->unique()
            ->values();
        if ($titleId) {
            $entryTitleIds->push($titleId);
        }
        if ($titleId === null && $entryTitleIds->count() === 1) {
            $titleId = (string) $entryTitleIds->first();
        }

        $entryTitleIds = $entryTitleIds->unique()->values();

        $gameRows = $entryTitleIds->isNotEmpty()
            ? Game::query()
                ->whereIn('titleid', $entryTitleIds->all())
                ->select(['id', 'titleid', 'title'])
                ->get()
            : collect();
        $gameIdByTitleId = $entryTitleIds->isNotEmpty()
            ? $gameRows
                ->pluck('id', 'titleid')
                ->mapWithKeys(fn ($id, $tid) => [strtoupper((string) $tid) => (int) $id])
                ->all()
            : [];
        $gameTitleByTitleId = $entryTitleIds->isNotEmpty()
            ? $gameRows
                ->pluck('title', 'titleid')
                ->mapWithKeys(fn ($title, $tid) => [strtoupper((string) $tid) => trim((string) $title)])
                ->filter(fn ($title) => $title !== '')
                ->all()
            : [];

        $titledbTitleByTitleId = $entryTitleIds->isNotEmpty()
            ? TitledbEntry::query()
                ->whereIn('titleid', $entryTitleIds->map(fn ($id) => strtolower((string) $id))->all())
                ->get(['titleid', 'title'])
                ->mapWithKeys(function (TitledbEntry $entry) {
                    $title = trim((string) $entry->title);
                    if ($title === '') {
                        return [];
                    }

                    return [strtoupper((string) $entry->titleid) => $title];
                })
                ->all()
            : [];
        $gameId = $titleId ? ($gameIdByTitleId[strtoupper($titleId)] ?? null) : null;
        $compatibilityMap = $this->resolveCompatibleBuildsByTitleId($entryTitleIds->all(), $resolver);
        $baseFallbackTitle = trim((string) ($data['title'] ?? ''))
            ?: trim((string) ($data['game_title'] ?? ''))
            ?: ($titleId ? ($gameTitleByTitleId[strtoupper($titleId)] ?? $titledbTitleByTitleId[strtoupper($titleId)] ?? '') : '');

        $summary = [
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
        ];

        DB::transaction(function () use (
            $entries,
            $data,
            $metadata,
            $titleId,
            $defaultPid,
            $gameId,
            $gameIdByTitleId,
            $gameTitleByTitleId,
            $titledbTitleByTitleId,
            $compatibilityMap,
            $baseFallbackTitle,
            &$summary
        ) {
            foreach ($entries as $entry) {
                $entryMetadata = $metadata;
                $entryMetadata['source'] = !empty($metadata['uploaded_filename']) ? 'txt_upload' : 'manual';
                if (($entry['source'] ?? null) === 'sectioned_txt') {
                    $entryMetadata['import_mode'] = 'sectioned_txt';
                }

                if (!empty($entry['description'])) {
                    $entryMetadata['parsed_description'] = $entry['description'];
                }
                if (!empty($entry['category'])) {
                    $entryMetadata['parsed_category'] = $entry['category'];
                }
                if (!empty($entry['build_label'])) {
                    $entryMetadata['parsed_build_label'] = $entry['build_label'];
                }
                if (!empty($entry['pid'])) {
                    $entryMetadata['parsed_pid'] = $entry['pid'];
                }
                if (!empty($entry['titleid'])) {
                    $entryMetadata['parsed_titleid'] = $entry['titleid'];
                }

                $entryTitleId = nps_normalize_titleid((string) ($entry['titleid'] ?? '')) ?: $titleId;
                $entryPidRaw = trim((string) ($entry['pid'] ?? '')) ?: ($defaultPid ?: null);
                $entryPid = $this->normalizeBuildId($entryPidRaw) ?: (is_string($entryPidRaw) ? strtoupper(trim($entryPidRaw)) : null);
                $entryBuildLabelRaw = trim((string) ($entry['build_label'] ?? '')) ?: trim((string) ($data['build_label'] ?? ''));
                if ($entryBuildLabelRaw === '' && $entryPid) {
                    $entryBuildLabelRaw = $entryPid;
                }
                $entryBuildLabel = $this->normalizeBuildId($entryBuildLabelRaw) ?: $entryBuildLabelRaw;
                if (!$entryPid) {
                    $entryPid = $this->normalizeBuildId($entryBuildLabelRaw);
                }
                $entryCategory = trim((string) ($entry['category'] ?? '')) ?: ($data['category'] ?? null);
                $entryDescription = trim((string) ($entry['description'] ?? '')) ?: ($data['description'] ?? null);
                $entryDescription = $this->cheatTextSanitizer->sanitizeDescription($entryDescription);
                $entryGameId = $entryTitleId
                    ? ($gameIdByTitleId[strtoupper($entryTitleId)] ?? null)
                    : $gameId;

                $entryTitle = trim((string) ($entry['title'] ?? ''));
                if ($entryTitle === '' || strcasecmp($entryTitle, 'Cheat importado') === 0) {
                    $entryTitle = $baseFallbackTitle;
                }
                if ($entryTitle === '' && $entryTitleId) {
                    $entryTitle = $gameTitleByTitleId[strtoupper($entryTitleId)]
                        ?? $titledbTitleByTitleId[strtoupper($entryTitleId)]
                        ?? '';
                }
                if ($entryTitle === '') {
                    $entryTitle = 'Cheat importado';
                }
                $entryTitle = $this->cheatTextSanitizer->sanitizeSectionTitle($entryTitle, true) ?: 'Cheat importado';

                if ($entryTitleId) {
                    $entryMetadata['resolved_titleid'] = $entryTitleId;
                    $entryMetadata['compatible_bids'] = array_slice((array) ($compatibilityMap[$entryTitleId] ?? []), 0, 40);
                }
                $normalizedEntryBid = $this->normalizeBuildId($entryBuildLabel);
                if ($normalizedEntryBid !== null) {
                    $entryMetadata['resolved_bid'] = $normalizedEntryBid;
                    if ($entryTitleId && !empty($compatibilityMap[$entryTitleId])) {
                        $entryMetadata['bid_compatible'] = in_array($normalizedEntryBid, $compatibilityMap[$entryTitleId], true);
                    }
                }

                $attributes = [
                    'created_by' => Auth::id(),
                    'title' => Str::limit($entryTitle, 120, ''),
                    'titleid' => $entryTitleId,
                    'pid' => $entryPid,
                ];

                $values = [
                    'game_id' => $entryGameId,
                    'description' => $entryDescription,
                    'code_snippet' => $entry['code'],
                    'category' => $entryCategory,
                    'visibility' => $data['visibility'],
                    'metadata' => $entryMetadata,
                    'is_active' => true,
                ];

                $cheat = Auth::user()->cheats()->where($attributes)->first();
                $changed = false;

                if (!$cheat) {
                    $cheat = Auth::user()->cheats()->create(array_merge($attributes, $values));
                    $summary['created']++;
                    $changed = true;
                } else {
                    $comparableMetadata = $entryMetadata;
                    ksort($comparableMetadata);
                    $currentMetadata = is_array($cheat->metadata) ? $cheat->metadata : [];
                    ksort($currentMetadata);

                    $dirtyPayload = [
                        'game_id' => $entryGameId,
                        'description' => $entryDescription,
                        'code_snippet' => $entry['code'],
                        'category' => $entryCategory,
                        'visibility' => $data['visibility'],
                        'metadata' => $comparableMetadata,
                        'is_active' => true,
                    ];

                    $currentPayload = [
                        'game_id' => $cheat->game_id,
                        'description' => $cheat->description,
                        'code_snippet' => $cheat->code_snippet,
                        'category' => $cheat->category,
                        'visibility' => $cheat->visibility,
                        'metadata' => $currentMetadata,
                        'is_active' => (bool) $cheat->is_active,
                    ];

                    if ($dirtyPayload !== $currentPayload) {
                        $cheat->fill($values);
                        $cheat->save();
                        $summary['updated']++;
                        $changed = true;
                    }
                }

                if ($entryBuildLabel !== '') {
                    $build = $cheat->builds()
                        ->where('build_label', $entryBuildLabel)
                        ->first();

                    $buildNotes = $data['compat_notes'] ?? null;
                    if (!$build) {
                        $cheat->builds()->create([
                            'build_label' => $entryBuildLabel,
                            'compatibility_notes' => $buildNotes,
                        ]);
                        $changed = true;
                    } elseif ((string) $build->compatibility_notes !== (string) $buildNotes) {
                        $build->compatibility_notes = $buildNotes;
                        $build->save();
                        $changed = true;
                    }
                }

                if (!$changed) {
                    $summary['skipped']++;
                }
            }
        });

        $message = 'Importação concluída.';
        if ($summary['created'] === 1 && $summary['updated'] === 0 && $summary['skipped'] === 0) {
            $message = 'Cheat cadastrado e aguardando validações da comunidade.';
        }
        Log::info('cheats_upload_completed', [
            'user_id' => (int) Auth::id(),
            'entries' => count($entries),
            'created' => (int) $summary['created'],
            'updated' => (int) $summary['updated'],
            'skipped' => (int) $summary['skipped'],
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);

        return back()
            ->with('success', $message)
            ->with('import_summary', $summary);
    }

    public function analyzeUpload(Request $request, SwitchCheatResolver $resolver): JsonResponse
    {
        $data = $request->validate([
            'cheats_file' => 'required|file|mimetypes:text/plain,text/x-asm,text/x-c,text/x-c++src,application/octet-stream,application/zip,application/x-zip-compressed|max:8192',
            'title' => 'nullable|string|max:120',
        ]);

        $uploadedFile = $request->file('cheats_file');
        if (!$uploadedFile) {
            return response()->json([
                'ok' => false,
                'error' => 'missing_file',
            ], 422);
        }

        $extension = strtolower((string) $uploadedFile->getClientOriginalExtension());
        $fallbackTitle = trim((string) ($data['title'] ?? ''));

        if ($extension === 'zip') {
            $entries = $this->parseCheatArchive($uploadedFile->getRealPath(), $fallbackTitle);
        } else {
            $contents = (string) file_get_contents($uploadedFile->getRealPath());
            $entries = $this->parseCheatEntries($contents, $fallbackTitle, true);
        }

        $titleIds = collect($entries)
            ->pluck('titleid')
            ->map(fn ($titleId) => nps_normalize_titleid((string) $titleId))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $bids = collect($entries)
            ->map(function (array $entry) {
                $buildLabel = trim((string) ($entry['build_label'] ?? ''));
                $pid = trim((string) ($entry['pid'] ?? ''));
                return $this->normalizeBuildId($buildLabel) ?: $this->normalizeBuildId($pid);
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $compatMap = $this->resolveCompatibleBuildsByTitleId($titleIds, $resolver);
        $sample = collect($entries)
            ->take(20)
            ->map(function (array $entry) use ($compatMap) {
                $titleId = nps_normalize_titleid((string) ($entry['titleid'] ?? ''));
                $bid = $this->normalizeBuildId((string) ($entry['build_label'] ?? ''))
                    ?: $this->normalizeBuildId((string) ($entry['pid'] ?? ''));
                $isCompatible = null;
                if ($titleId && $bid && !empty($compatMap[$titleId])) {
                    $isCompatible = in_array($bid, $compatMap[$titleId], true);
                }

                return [
                    'title' => trim((string) ($entry['title'] ?? '')),
                    'titleid' => $titleId,
                    'bid' => $bid,
                    'compatible' => $isCompatible,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'total_entries' => count($entries),
            'titleids' => $titleIds,
            'bids' => $bids,
            'sample' => $sample,
            'compatible_bids_by_titleid' => $compatMap,
        ]);
    }

    public function searchGames(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        if ($query === '' || mb_strlen($query) < 2) {
            return response()->json(['items' => []]);
        }

        $like = '%' . $query . '%';
        $games = Game::query()
            ->select(['titleid', 'title'])
            ->where(function (Builder $builder) use ($like, $query) {
                $builder
                    ->where('title', 'like', $like)
                    ->orWhere('titleid', 'like', '%' . strtoupper($query) . '%');
            })
            ->orderByRaw('CASE WHEN title IS NULL OR title = "" THEN 1 ELSE 0 END')
            ->orderBy('title')
            ->limit(20)
            ->get();

        $items = $games
            ->map(function (Game $game) {
                $titleId = nps_normalize_titleid((string) $game->titleid);
                if ($titleId === null) {
                    return null;
                }

                return [
                    'titleid' => $titleId,
                    'title' => trim((string) $game->title) ?: $titleId,
                    'source' => 'games',
                ];
            })
            ->filter()
            ->keyBy('titleid');

        if ($items->count() < 20) {
            $titledbRows = TitledbEntry::query()
                ->select(['titleid', 'title'])
                ->where('title', 'like', $like)
                ->limit(20)
                ->get();

            foreach ($titledbRows as $row) {
                $titleId = nps_normalize_titleid((string) $row->titleid);
                if ($titleId === null || $items->has($titleId)) {
                    continue;
                }

                $items->put($titleId, [
                    'titleid' => $titleId,
                    'title' => trim((string) $row->title) ?: $titleId,
                    'source' => 'titledb',
                ]);
            }
        }

        return response()->json([
            'items' => $items->values()->take(20)->all(),
        ]);
    }

    public function titleBuilds(Request $request, SwitchCheatResolver $resolver): JsonResponse
    {
        $titleId = nps_normalize_titleid((string) $request->query('titleid'));
        if ($titleId === null) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid_titleid',
                'bids' => [],
            ], 422);
        }

        $buildMap = $this->resolveCompatibleBuildsByTitleId([$titleId], $resolver);
        $titleFromGame = Game::query()
            ->where('titleid', $titleId)
            ->value('title');
        $titleFromTitledb = TitledbEntry::query()
            ->where('titleid', strtolower($titleId))
            ->value('title');

        return response()->json([
            'ok' => true,
            'titleid' => $titleId,
            'title' => trim((string) ($titleFromGame ?: $titleFromTitledb ?: '')),
            'bids' => $buildMap[$titleId] ?? [],
        ]);
    }

    public function validateCheat(Cheat $cheat, Request $request)
    {
        $data = $request->validate([
            'result' => 'required|in:works,fails',
            'notes' => 'nullable|string|max:800',
        ]);

        CheatValidation::updateOrCreate(
            ['cheat_id' => $cheat->id, 'user_id' => Auth::id()],
            ['result' => $data['result'], 'notes' => $data['notes'] ?? null]
        );

        return back()->with('success', 'Sua validação foi registrada. Obrigado!');
    }

    public function syncCheatSlips(string $titleId, \App\Services\CheatSlipsService $service)
    {
        $result = $service->syncCheatsForTitleId($titleId);

        if ($result['ok']) {
            $counts = $result['counts'];
            return back()->with('success', "CheatSlips sincronizado! Criados: {$counts['created']}, Atualizados: {$counts['updated']}.");
        }

        return back()->with('error', "Falha ao sincronizar com CheatSlips: " . ($result['error'] ?? 'Erro desconhecido'));
    }

    private function buildMetadata(Request $request): array
    {
        $metadata = [];

        foreach (['game_title', 'game_platform'] as $field) {
            if ($value = $request->input($field)) {
                $metadata[$field] = $value;
            }
        }

        if ($compatNotes = $request->input('compat_notes')) {
            $metadata['compatibility_notes'] = $compatNotes;
        }

        return $metadata;
    }

    private function parseCheatEntries(string $content, string $fallbackTitle, bool $fromFile = false): array
    {
        $normalized = trim(str_replace("\r\n", "\n", preg_replace('/^\xEF\xBB\xBF/', '', $content)));
        if ($normalized === '') {
            return [];
        }

        $lines = preg_split('/\n/', $normalized) ?: [];
        $entries = [];
        $currentTitle = $fallbackTitle;
        $currentLines = [];
        $currentMeta = [];
        $hasSectionHeaders = false;

        foreach ($lines as $line) {
            if (preg_match('/^\[(.+)\]\s*$/', trim($line), $matches)) {
                $hasSectionHeaders = true;
                $this->pushCheatEntry($entries, $currentTitle, $currentLines, $currentMeta, $fromFile);
                $currentTitle = trim((string) $matches[1]) ?: $fallbackTitle;
                $currentLines = [$line];
                $currentMeta = [];
                continue;
            }

            if (preg_match('/^\s*@(?P<key>build|build_label|pid|titleid|category|description)\s*:\s*(?P<value>.+)\s*$/i', trim($line), $matches)) {
                $key = strtolower((string) $matches['key']);
                $value = trim((string) $matches['value']);
                if ($value !== '') {
                    $normalizedKey = match ($key) {
                        'build' => 'build_label',
                        default => $key,
                    };
                    $currentMeta[$normalizedKey] = $value;
                }
                continue;
            }

            $currentLines[] = rtrim($line);
        }

        $this->pushCheatEntry($entries, $currentTitle, $currentLines, $currentMeta, $fromFile);

        if (!$hasSectionHeaders && count($entries) === 1) {
            $entries[0]['title'] = $fallbackTitle;
        }

        return array_values(array_filter($entries, fn (array $entry) => trim((string) ($entry['code'] ?? '')) !== ''));
    }

    private function parseCheatArchive(string $archivePath, string $fallbackTitle): array
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            return [];
        }

        $entries = [];
        $processedTxtFiles = 0;
        $maxTxtFiles = 400;
        $maxTxtBytesPerFile = 1024 * 1024; // 1MB
        $maxTotalTxtBytes = 12 * 1024 * 1024; // 12MB
        $processedBytes = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }

            if (strtolower((string) pathinfo($name, PATHINFO_EXTENSION)) !== 'txt') {
                continue;
            }
            if ($processedTxtFiles >= $maxTxtFiles) {
                break;
            }

            $stat = $zip->statIndex($i);
            $fileSize = (int) ($stat['size'] ?? 0);
            if ($fileSize <= 0 || $fileSize > $maxTxtBytesPerFile) {
                continue;
            }
            if (($processedBytes + $fileSize) > $maxTotalTxtBytes) {
                break;
            }

            $contents = (string) $zip->getFromIndex($i);
            if (trim($contents) === '') {
                continue;
            }
            $processedTxtFiles++;
            $processedBytes += $fileSize;

            $pathParts = array_values(array_filter(explode('/', str_replace('\\', '/', $name))));
            $basename = strtoupper((string) pathinfo($name, PATHINFO_FILENAME));
            $inferredPid = preg_match('/^[A-F0-9]{16}$/', $basename) ? $basename : null;
            $inferredTitleId = null;

            foreach ($pathParts as $part) {
                $candidate = strtoupper((string) pathinfo($part, PATHINFO_FILENAME));
                if (preg_match('/^[A-F0-9]{16}$/', $candidate) && $candidate !== $inferredPid) {
                    $inferredTitleId = $candidate;
                    break;
                }
            }

            $entryFallbackTitle = trim((string) pathinfo($name, PATHINFO_FILENAME)) ?: $fallbackTitle;
            $parsed = $this->parseCheatEntries($contents, $entryFallbackTitle, true);

            foreach ($parsed as $entry) {
                if ($inferredPid && empty($entry['pid'])) {
                    $entry['pid'] = $inferredPid;
                }
                if ($inferredTitleId && empty($entry['titleid'])) {
                    $entry['titleid'] = $inferredTitleId;
                }
                $entry['source'] = 'zip_upload';
                $entry['archive_entry'] = $name;
                $entries[] = $entry;
            }
        }

        $zip->close();

        return $entries;
    }

    private function pushCheatEntry(array &$entries, string $title, array $lines, array $meta, bool $fromFile): void
    {
        $code = trim(implode("\n", $lines));
        if ($code === '') {
            return;
        }

        $sanitizedPayload = $this->cheatTextSanitizer->sanitizeCheatText($code, true);
        $sanitizedCode = trim((string) ($sanitizedPayload['text'] ?? ''));
        if ($sanitizedCode === '') {
            return;
        }

        $rawTitle = trim((string) ($meta['title'] ?? '')) ?: trim($title) ?: 'Cheat importado';
        $safeTitle = $this->cheatTextSanitizer->sanitizeSectionTitle($rawTitle, true);
        if ($safeTitle === '') {
            $safeTitle = 'Cheat importado';
        }

        $entries[] = [
            'title' => Str::limit($safeTitle, 120, ''),
            'code' => $sanitizedCode . "\n",
            'description' => $this->cheatTextSanitizer->sanitizeDescription($meta['description'] ?? null),
            'category' => $meta['category'] ?? null,
            'build_label' => $meta['build_label'] ?? null,
            'pid' => isset($meta['pid']) ? strtoupper((string) $meta['pid']) : null,
            'titleid' => isset($meta['titleid']) ? strtoupper((string) $meta['titleid']) : null,
            'source' => $fromFile ? 'sectioned_txt' : 'manual',
        ];
    }

    private function groupGames($cheats)
    {
        $titleIds = $cheats
            ->pluck('titleid')
            ->filter(fn ($id) => !empty($id) && $id !== 'unknown')
            ->unique()
            ->values();

        $gameTitles = collect();
        if ($titleIds->isNotEmpty()) {
            $gameTitles = Game::query()
                ->whereIn('titleid', $titleIds->all())
                ->whereNotNull('title')
                ->select('titleid', 'title')
                ->orderByDesc('id')
                ->get()
                ->unique('titleid')
                ->mapWithKeys(fn ($game) => [(string)$game->titleid => (string)$game->title]);
        }

        $grouped = $cheats->groupBy(fn ($cheat) => $cheat->titleid ?: 'unknown');
        return $grouped->map(function ($collection, $titleId) use ($gameTitles) {
            $sample = $collection->first();
            $metadata = is_array($sample->metadata ?? null) ? $sample->metadata : [];
            $gameTitle = $gameTitles->get((string)$titleId);
            $label = $metadata['game_title']
                ?? $gameTitle
                ?? $metadata['title_directory']
                ?? $titleId;
            return [
                'titleId' => $titleId,
                'label' => $label,
                'cheats' => $collection,
            ];
        })->values();
    }

    private function normalizeBuildId(?string $buildId): ?string
    {
        $raw = strtoupper(trim((string) $buildId));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/([A-F0-9]{16})/', $raw, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private function resolveCompatibleBuildsByTitleId(array $titleIds, SwitchCheatResolver $resolver): array
    {
        $normalizedTitleIds = collect($titleIds)
            ->map(fn ($titleId) => nps_normalize_titleid((string) $titleId))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($normalizedTitleIds === []) {
            return [];
        }

        $result = [];
        $statusMap = $resolver->statusMany($normalizedTitleIds, true);

        foreach ($normalizedTitleIds as $titleId) {
            $sourceBuilds = collect((array) data_get($statusMap, $titleId . '.available_build_ids', []))
                ->map(fn ($buildId) => $this->normalizeBuildId((string) $buildId))
                ->filter()
                ->values()
                ->all();

            $titledbBuilds = $this->extractBuildIdsFromTitledb($titleId);
            $result[$titleId] = array_values(array_unique(array_merge($sourceBuilds, $titledbBuilds)));
        }

        return $result;
    }

    private function extractBuildIdsFromTitledb(string $titleId): array
    {
        $entry = TitledbEntry::query()
            ->where('titleid', strtolower($titleId))
            ->first(['cheats', 'cnmts', 'ncas']);

        if (!$entry) {
            return [];
        }

        $buildIds = [];
        $pushBuild = function (?string $candidate) use (&$buildIds): void {
            $normalized = $this->normalizeBuildId($candidate);
            if ($normalized !== null) {
                $buildIds[] = $normalized;
            }
        };

        foreach (array_keys((array) ($entry->cheats ?? [])) as $cheatBuildId) {
            $pushBuild((string) $cheatBuildId);
        }

        $scan = function ($value) use (&$scan, $pushBuild): void {
            if (is_array($value)) {
                foreach ($value as $item) {
                    $scan($item);
                }
                return;
            }

            if (is_string($value)) {
                if (preg_match_all('/[A-Fa-f0-9]{16,32}/', $value, $matches)) {
                    foreach ($matches[0] as $token) {
                        $pushBuild($token);
                    }
                }
            }
        };

        $scan((array) ($entry->cnmts ?? []));
        $scan((array) ($entry->ncas ?? []));

        return array_values(array_unique($buildIds));
    }
}
