<?php

namespace App\Http\Controllers;

use App\Jobs\DispatchB2TranslationImportsJob;
use App\Models\Game;
use App\Models\ModuleBuild;
use App\Models\Setting;
use App\Models\Translation;
use App\Models\User;
use App\Services\Storage\B2StorageProvider;
use App\Services\TranslationArchiveInspector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class TranslationController extends Controller
{
    public function __construct(
        private TranslationArchiveInspector $inspector,
        private \App\Services\TranslationImportService $importService
    ) {}

    public function publicIndex(Request $request)
    {
        $term = trim((string)$request->query('q', ''));
        if (!$this->translationsFeatureAvailable()) {
            $translations = $this->emptyPaginator(12, 'page');

            return view('translations.public', [
                'translations' => $translations,
                'searchTerm' => $term,
                'gameGroups' => collect(),
            ]);
        }

        $translations = Translation::public()
            ->with(['creator', 'builds'])
            ->when($term !== '', function (Builder $query) use ($term) {
                $like = '%' . $term . '%';
                $query->where(function (Builder $sub) use ($like) {
                    $sub->where('title', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('titleid', 'like', $like);
                });
            })
            ->orderByDesc('created_at')
            ->paginate(12)
            ->withQueryString();

        return view('translations.public', [
            'translations' => $translations,
            'searchTerm' => $term,
            'gameGroups' => $this->groupGames($translations->getCollection()),
        ]);
    }

    public function manage(Request $request)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $term = trim((string)$request->query('q', ''));
        $letters = array_merge(['#'], range('A', 'Z'));
        $letterRequest = (string)$request->query('letter', '');
        $activeLetter = strtoupper(substr($letterRequest, 0, 1));
        if (!in_array($activeLetter, $letters, true)) {
            $activeLetter = null;
        }

        if (!$this->translationsFeatureAvailable()) {
            $translations = $this->emptyPaginator(10, 'page');

            return view('translations.manage', [
                'translations' => $translations,
                'term' => $term,
                'letters' => $letters,
                'activeLetter' => $activeLetter,
                'gameGroups' => collect(),
                'canManageTranslations' => true,
                'translationsCreateUrl' => route('translations.create'),
            ]);
        }

        $query = Translation::query()
            ->with(['creator', 'builds'])
            ->when($term !== '', function (Builder $builder) use ($term) {
                $like = '%' . $term . '%';
                $builder->where(function (Builder $sub) use ($like) {
                    $sub->where('title', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('titleid', 'like', $like)
                        ->orWhere('archive_name', 'like', $like)
                        ->orWhere('metadata->game_title', 'like', $like)
                        ->orWhereHas('builds', function (Builder $buildQuery) use ($like) {
                            $buildQuery->where('build_id', 'like', $like)
                                ->orWhere('build_label', 'like', $like)
                                ->orWhere('compatibility_notes', 'like', $like);
                        });
                });
            })
            ->orderByDesc('created_at');

        if ($activeLetter) {
            $base = "LEFT(COALESCE(NULLIF(title, ''), ' '), 1)";
            if ($activeLetter === '#') {
                $query->whereRaw("($base = '' OR $base REGEXP '^[^A-Za-z]')");
            } else {
                $query->whereRaw("UPPER($base) = ?", [$activeLetter]);
            }
        }

        $translations = $query->paginate(10)->withQueryString();

        return view('translations.manage', [
            'translations' => $translations,
            'term' => $term,
            'letters' => $letters,
            'activeLetter' => $activeLetter,
            'gameGroups' => $this->groupGames($translations->getCollection()),
            'canManageTranslations' => true,
            'translationsCreateUrl' => route('translations.create'),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $analysisToken = trim((string)(
        $request->query('analysis')
            ?: old('analysis_token')
            ?: session('translation_analysis_token')
        ));

        return view('translations.create', [
            'analysis' => $this->resolveAnalysis($analysisToken),
            'analysisToken' => $analysisToken !== '' ? $analysisToken : null,
            'canManageTranslations' => true,
            'translationsAvailable' => $this->translationsFeatureAvailable(),
            'translationsManageUrl' => $this->applicationRouteUrl('translations.manage'),
            // Keep analyze upload on the same origin to avoid browser TLS/CORS issues
            // when an external upload host is misconfigured.
            'translationsAnalyzeUrl' => $this->applicationRouteUrl('translations.analyze'),
        ]);
    }

    public function analyze(Request $request)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        Log::info('translation analyze request received', [
            'user_id' => Auth::id() ?? 0,
            'ip' => $request->ip(),
            'content_length' => (int) ($request->server('CONTENT_LENGTH') ?? 0),
            'content_type' => (string) ($request->server('CONTENT_TYPE') ?? ''),
            'has_archive_file' => $request->hasFile('archive_file'),
        ]);

        try {
            if (!$this->translationsFeatureAvailable()) {
                $errorMessage = 'O módulo de traduções ainda não está disponível neste ambiente. Rode as migrations de translations e translation_builds.';

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => $errorMessage,
                    ], 422);
                }

                return back()->withErrors([
                    'archive_file' => $errorMessage,
                ])->withInput();
            }

            $data = $request->validate([
                'archive_file' => 'required|file|max:1048576',
                'titleid' => 'nullable|string|max:16',
            ], [
                'archive_file.required' => 'Selecione um arquivo compactado antes de analisar.',
                'archive_file.file' => 'O envio precisa ser um arquivo valido.',
                'archive_file.max' => 'O arquivo ultrapassa o limite permitido para analise.',
                'titleid.max' => 'O TitleID esperado pode ter no maximo 16 caracteres.',
            ]);

            $uploadedFile = $request->file('archive_file');
            Log::info('translation analyze file metadata', [
                'user_id' => Auth::id() ?? 0,
                'name' => $uploadedFile?->getClientOriginalName(),
                'size_bytes' => (int) ($uploadedFile?->getSize() ?? 0),
                'mime' => (string) ($uploadedFile?->getClientMimeType() ?? ''),
            ]);
            $normalizedTitleId = nps_normalize_titleid($data['titleid'] ?? null);
            $inspection = $this->inspector->inspect($uploadedFile->getRealPath(), $normalizedTitleId, false);

            if (!($inspection['ok'] ?? false)) {
                $debugCopyPath = $this->storeDebugTranslationUpload($uploadedFile, 'analyze');
                $this->captureFailedTranslationUpload($uploadedFile, $inspection, 'analyze', $debugCopyPath);

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => $this->translationInspectionMessage($inspection),
                    ], 422);
                }

                return redirect()
                    ->to($this->applicationRouteUrl('translations.create'))
                    ->withErrors(['archive_file' => $this->translationInspectionMessage($inspection)])
                    ->withInput();
            }

            if (($inspection['auto_import'] ?? false) && !empty($inspection['packages'])) {
                $inspection = $this->inspector->inspect($uploadedFile->getRealPath(), $normalizedTitleId, true);
                if (!($inspection['ok'] ?? false)) {
                    $debugCopyPath = $this->storeDebugTranslationUpload($uploadedFile, 'analyze');
                    $this->captureFailedTranslationUpload($uploadedFile, $inspection, 'analyze', $debugCopyPath);

                    if ($request->expectsJson()) {
                        return response()->json([
                            'message' => $this->translationInspectionMessage($inspection),
                        ], 422);
                    }

                    return redirect()
                        ->to($this->applicationRouteUrl('translations.create'))
                        ->withErrors(['archive_file' => $this->translationInspectionMessage($inspection)])
                        ->withInput();
                }

                try {
                    $result = $this->autoImportInspectedPackages($uploadedFile->getClientOriginalName(), $inspection);
                } finally {
                    $this->cleanupTemporaryPath($inspection['cleanup_path'] ?? null);
                }

                $redirectUrl = $this->applicationRouteUrl('translations.manage');
                $successMessage = $result['message'];

                if ($request->expectsJson()) {
                    session()->flash('success', $successMessage);
                    session()->flash('import_summary', $result['summary']);

                    return response()->json([
                        'redirect_url' => $redirectUrl,
                        'message' => $successMessage,
                    ]);
                }

                return redirect()
                    ->to($redirectUrl)
                    ->with('success', $successMessage)
                    ->with('import_summary', $result['summary']);
            }

            $analysis = $this->storeAnalyzedArchive($uploadedFile, $inspection);

            $redirectUrl = $this->applicationRouteUrl('translations.create', ['analysis' => $analysis['token']]);

            if ($request->expectsJson()) {
                session()->flash('success', 'Arquivo validado. Revise os dados sugeridos e conclua a disponibilização.');
                session()->flash('translation_analysis_token', $analysis['token']);

                return response()->json([
                    'redirect_url' => $redirectUrl,
                    'message' => 'Arquivo validado. Revise os dados sugeridos e conclua a disponibilização.',
                ]);
            }

            return redirect()
                ->to($redirectUrl)
                ->with('success', 'Arquivo validado. Revise os dados sugeridos e conclua a disponibilização.')
                ->with('translation_analysis_token', $analysis['token']);
        } catch (ValidationException $e) {
            $message = collect($e->errors())
                ->flatten()
                ->filter()
                ->first() ?: 'Nao foi possivel validar o envio.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        } catch (\Throwable $e) {
            Log::error('translation analyze failed unexpectedly', [
                'user_id' => Auth::id() ?? 4809,
                'titleid' => $request->input('titleid'),
                'archive_name' => $request->file('archive_file')?->getClientOriginalName(),
                'message' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'O servidor falhou ao analisar o pacote. Tente compactar em ZIP ou envie um arquivo menor.',
                ], 500);
            }

            return back()->withErrors([
                'archive_file' => 'O servidor falhou ao analisar o pacote. Tente compactar em ZIP ou envie um arquivo menor.',
            ])->withInput();
        }
    }

    public function analyzeChunk(Request $request)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'upload_token' => 'required|string|max:120',
            'chunk_index' => 'required|integer|min:0|max:200000',
            'total_chunks' => 'required|integer|min:1|max:200000',
            'archive_name' => 'required|string|max:255',
            'chunk' => 'required|file|max:20480',
        ]);

        $token = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $data['upload_token']) ?: '';
        if ($token === '') {
            return response()->json(['message' => 'Token de upload inválido.'], 422);
        }

        $chunkFile = $request->file('chunk');
        $userId = (int) (Auth::id() ?? 0);
        $basePath = storage_path("app/tmp/translation-chunks/{$userId}/{$token}");
        $partsPath = $basePath . '/parts';
        if (!is_dir($partsPath) && !@mkdir($partsPath, 0755, true) && !is_dir($partsPath)) {
            return response()->json(['message' => 'Falha ao preparar diretório temporário.'], 500);
        }

        $meta = [
            'archive_name' => (string) $data['archive_name'],
            'total_chunks' => (int) $data['total_chunks'],
            'updated_at' => now()->toIso8601String(),
        ];
        @file_put_contents($basePath . '/meta.json', json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $partPath = sprintf('%s/part_%06d.bin', $partsPath, (int) $data['chunk_index']);
        $stored = $this->putLocalFileStreamFromPath($partPath, (string) $chunkFile->getRealPath());
        if (!$stored) {
            return response()->json(['message' => 'Falha ao salvar parte do upload.'], 500);
        }

        return response()->json(['ok' => true]);
    }

    public function analyzeComplete(Request $request)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'upload_token' => 'required|string|max:120',
            'titleid' => 'nullable|string|max:16',
        ]);

        $token = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $data['upload_token']) ?: '';
        if ($token === '') {
            return response()->json(['message' => 'Token de upload inválido.'], 422);
        }

        $userId = (int) (Auth::id() ?? 0);
        $basePath = storage_path("app/tmp/translation-chunks/{$userId}/{$token}");
        $partsPath = $basePath . '/parts';
        $metaPath = $basePath . '/meta.json';
        $meta = is_file($metaPath) ? json_decode((string) @file_get_contents($metaPath), true) : null;

        if (!is_array($meta) || !is_dir($partsPath)) {
            return response()->json(['message' => 'Upload parcial expirado ou inválido.'], 422);
        }

        $totalChunks = max(1, (int) ($meta['total_chunks'] ?? 0));
        $archiveName = trim((string) ($meta['archive_name'] ?? 'translation.zip'));
        $assembledPath = $basePath . '/assembled_' . (string) Str::uuid() . '.bin';
        $output = @fopen($assembledPath, 'wb');
        if (!is_resource($output)) {
            return response()->json(['message' => 'Falha ao montar arquivo enviado.'], 500);
        }

        try {
            for ($i = 0; $i < $totalChunks; $i++) {
                $partPath = sprintf('%s/part_%06d.bin', $partsPath, $i);
                if (!is_file($partPath)) {
                    return response()->json(['message' => 'Partes de upload ausentes.'], 422);
                }
                $input = @fopen($partPath, 'rb');
                if (!is_resource($input)) {
                    return response()->json(['message' => 'Falha ao ler parte do upload.'], 500);
                }
                try {
                    stream_copy_to_stream($input, $output);
                } finally {
                    fclose($input);
                }
            }
        } finally {
            fclose($output);
        }

        try {
            $normalizedTitleId = nps_normalize_titleid($data['titleid'] ?? null);
            $uploadedFile = new UploadedFile($assembledPath, $archiveName, null, null, true);
            $inspection = $this->inspector->inspect($uploadedFile->getRealPath(), $normalizedTitleId, false);

            if (!($inspection['ok'] ?? false)) {
                return response()->json([
                    'message' => $this->translationInspectionMessage($inspection),
                ], 422);
            }

            if (($inspection['auto_import'] ?? false) && !empty($inspection['packages'])) {
                $inspection = $this->inspector->inspect($uploadedFile->getRealPath(), $normalizedTitleId, true);
                if (!($inspection['ok'] ?? false)) {
                    return response()->json([
                        'message' => $this->translationInspectionMessage($inspection),
                    ], 422);
                }

                try {
                    $result = $this->autoImportInspectedPackages($archiveName, $inspection);
                } finally {
                    $this->cleanupTemporaryPath($inspection['cleanup_path'] ?? null);
                }

                return response()->json([
                    'redirect_url' => $this->applicationRouteUrl('translations.manage'),
                    'message' => $result['message'],
                ]);
            }

            $analysis = $this->storeAnalyzedArchive($uploadedFile, $inspection);

            return response()->json([
                'redirect_url' => $this->applicationRouteUrl('translations.create', ['analysis' => $analysis['token']]),
                'message' => 'Arquivo validado. Revise os dados sugeridos e conclua a disponibilização.',
            ]);
        } finally {
            $this->cleanupTemporaryPath($basePath);
            if (is_file($assembledPath)) {
                @unlink($assembledPath);
            }
        }
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        if (!$this->translationsFeatureAvailable()) {
            return back()->withErrors([
                'archive_file' => 'O módulo de traduções ainda não está disponível neste ambiente. Rode as migrations de translations e translation_builds.',
            ])->withInput();
        }

        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:120',
            'titleid' => 'required|string|max:16',
            'description' => 'nullable|string|max:2000',
            'visibility' => 'required|in:public,private',
            'has_dubbing' => 'nullable|boolean',
            'compatible_build_ids' => 'nullable|string|max:4000',
            'build_label' => 'nullable|string|max:120',
            'compat_notes' => 'nullable|string|max:800',
            'analysis_token' => 'nullable|string|max:120',
            'archive_file' => 'nullable|file|max:1048576',
        ]);
        $validator->after(function ($validator) use ($request) {
            if (!$request->filled('analysis_token') && !$request->hasFile('archive_file')) {
                $validator->errors()->add('archive_file', 'Envie um arquivo compactado para análise.');
            }

            if (nps_normalize_titleid((string)$request->input('titleid')) === null) {
                $validator->errors()->add('titleid', 'Informe um TitleID válido com 16 caracteres hexadecimais.');
            }
        });
        $data = $validator->validate();

        $analysisToken = trim((string)($data['analysis_token'] ?? ''));
        $analysis = $this->resolveAnalysis($analysisToken);
        $uploadedFile = $request->file('archive_file');
        $normalizedTitleId = nps_normalize_titleid($data['titleid'] ?? null);
        $hasDubbing = $request->boolean('has_dubbing');

        if ($analysis === null && !$uploadedFile) {
            return redirect()
                ->to($this->applicationRouteUrl('translations.create'))
                ->withErrors(['archive_file' => 'A análise expirou ou não está mais disponível. Envie o arquivo novamente.'])
                ->withInput();
        }

        if ($analysis) {
            $titleId = (string)($analysis['title_id'] ?? '');
            if ($normalizedTitleId !== null && $normalizedTitleId !== $titleId) {
                return back()->withErrors([
                    'titleid' => 'O TitleID informado não confere com o pacote já analisado.',
                ])->withInput();
            }

            $storedAnalysisPath = trim((string)(($analysis['raw_archive_path'] ?? '') ?: ($analysis['normalized_archive_path'] ?? '')));
            $resolvedAnalysisPath = $storedAnalysisPath !== '' ? Storage::disk('local')->path($storedAnalysisPath) : '';
            if ($resolvedAnalysisPath === '' || !is_file($resolvedAnalysisPath)) {
                $this->forgetAnalysis($analysisToken);

                return redirect()
                    ->to($this->applicationRouteUrl('translations.create'))
                    ->withErrors(['archive_file' => 'A análise expirou. Envie o arquivo novamente.'])
                    ->withInput();
            }

            $sourceArchiveName = (string)($analysis['source_archive_name'] ?? 'translation.zip');
            if (!empty($analysis['raw_archive_path'])) {
                $inspection = $this->inspector->inspect($resolvedAnalysisPath, $normalizedTitleId, true);

                if (!($inspection['ok'] ?? false)) {
                    return back()->withErrors([
                        'archive_file' => $this->translationInspectionMessage($inspection),
                    ])->withInput();
                }

                $normalizedArchivePath = (string)($inspection['normalized_archive_path'] ?? '');
                $cleanupPath = $inspection['cleanup_path'] ?? null;
            } else {
                $normalizedArchivePath = $resolvedAnalysisPath;
                $inspection = $analysis['inspection'] ?? [];
                $cleanupPath = null;
            }
        } else {
            $inspection = $this->inspector->inspect($uploadedFile->getRealPath(), $normalizedTitleId);

            if (!($inspection['ok'] ?? false)) {
                $debugCopyPath = $this->storeDebugTranslationUpload($uploadedFile, 'store');
                $this->captureFailedTranslationUpload($uploadedFile, $inspection, 'store', $debugCopyPath);

                return back()->withErrors([
                    'archive_file' => $this->translationInspectionMessage($inspection),
                ])->withInput();
            }

            $titleId = (string)($inspection['title_id'] ?? '');
            $normalizedArchivePath = (string)($inspection['normalized_archive_path'] ?? $uploadedFile->getRealPath());
            $sourceArchiveName = $uploadedFile->getClientOriginalName();
            $cleanupPath = $inspection['cleanup_path'] ?? null;
        }

        try {
            $result = $this->importService->persistTranslationPackage(
                titleId: $titleId,
                normalizedArchivePath: $normalizedArchivePath,
                sourceArchiveName: $sourceArchiveName,
                inspection: $inspection,
                title: (string)$data['title'],
                description: $data['description'] ?? null,
                visibility: (string)$data['visibility'],
                hasDubbing: $hasDubbing,
                buildIds: $this->parseBuildIds((string)$data['compatible_build_ids']),
                buildLabel: $data['build_label'] ?? null,
                compatibilityNotes: $data['compat_notes'] ?? null,
            );
        } finally {
            $this->cleanupTemporaryPath($cleanupPath);
            if ($analysisToken !== '') {
                $this->forgetAnalysis($analysisToken);
            }
        }

        $summary = $result['summary'];

        return redirect()
            ->to($this->applicationRouteUrl('translations.manage'))
            ->with('success', 'Tradução disponibilizada com sucesso.')
            ->with('import_summary', $summary);
    }

    public function destroy(Request $request, Translation $translation)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $archivePath = trim((string)$translation->archive_path);
        $title = (string)($translation->title ?: $translation->titleid);

        DB::transaction(function () use ($translation) {
            $translation->delete();
        });

        if ($archivePath !== '') {
            $this->deleteTranslationArchive($archivePath);
        }

        return redirect()
            ->to($this->applicationRouteUrl('translations.manage', $request->query()))
            ->with('success', 'Tradução removida com sucesso: ' . $title . '.');
    }

    public function destroyByTitleId(Request $request, string $titleid)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $normalizedTitleId = nps_normalize_titleid($titleid);
        abort_unless($normalizedTitleId !== null, 422);

        $translations = Translation::query()
            ->where('titleid', $normalizedTitleId)
            ->get();

        if ($translations->isEmpty()) {
            return redirect()
                ->to($this->applicationRouteUrl('translations.manage', $request->query()))
                ->with('success', 'Nenhuma tradução encontrada para o TitleID ' . $normalizedTitleId . '.');
        }

        $archivePaths = [];
        $titles = [];

        DB::transaction(function () use ($translations, &$archivePaths, &$titles) {
            foreach ($translations as $translation) {
                $archivePath = trim((string) $translation->archive_path);
                if ($archivePath !== '') {
                    $archivePaths[] = $archivePath;
                }

                $titles[] = (string) ($translation->title ?: $translation->titleid);

                $translation->delete();
            }
        });

        foreach (array_values(array_unique($archivePaths)) as $archivePath) {
            $this->deleteTranslationArchive($archivePath);
        }

        $deletedCount = $translations->count();
        $titleList = implode(', ', array_values(array_unique(array_filter($titles))));

        return redirect()
            ->to($this->applicationRouteUrl('translations.manage', $request->query()))
            ->with('success', $deletedCount > 1
                ? "Excluídas {$deletedCount} traduções do TitleID {$normalizedTitleId}: {$titleList}."
                : 'Tradução removida para o TitleID ' . $normalizedTitleId . '.');
    }

    public function detail(Translation $translation)
    {
        $translation->load('builds');

        $canManageTranslations = (bool) (Auth::user()?->isSuperAdmin());

        return view('translations.detail', compact('translation', 'canManageTranslations'));
    }

    public function update(Request $request, Translation $translation)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'title' => 'required|string|max:120',
            'description' => 'nullable|string|max:2000',
            'visibility' => 'required|in:public,private',
            'has_dubbing' => 'nullable|boolean',
            'compatible_build_ids' => 'nullable|string|max:4000',
            'build_label' => 'nullable|string|max:120',
            'compat_notes' => 'nullable|string|max:800',
        ]);

        $titleId = nps_normalize_titleid((string)$translation->titleid);
        abort_unless($titleId !== null, 422);

        $buildIds = $this->parseBuildIds((string)($data['compatible_build_ids'] ?? ''));
        $hasDubbing = $request->boolean('has_dubbing');

        DB::transaction(function () use ($translation, $data, $titleId, $buildIds, $hasDubbing) {
            $metadata = is_array($translation->metadata) ? $translation->metadata : [];
            $metadata['has_dubbing'] = $hasDubbing;
            $metadata['variant'] = $hasDubbing ? 'translation_with_dubbing' : 'translation_only';

            $translation->fill([
                'title' => (string)$data['title'],
                'description' => $data['description'] ?? null,
                'visibility' => (string)$data['visibility'],
                'has_dubbing' => $hasDubbing,
                'metadata' => $metadata,
                'approved_by' => Auth::id() ?? 4809,
            ]);
            $translation->save();

            $this->importService->syncBuilds(
                $translation,
                $titleId,
                (string)$data['title'],
                $buildIds,
                $data['build_label'] ?? null,
                $data['compat_notes'] ?? null,
            );
        });

        return redirect()
            ->to($this->applicationRouteUrl('translations.manage', $request->query()))
            ->with('success', 'Tradução atualizada com sucesso: ' . (string)$translation->title . '.');
    }

    public function publish(Request $request, Translation $translation)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        if ($translation->visibility === 'public') {
            return redirect()
                ->back()
                ->with('success', 'Tradução já estava pública: ' . (string)($translation->title ?: $translation->titleid) . '.');
        }

        $translation->fill([
            'visibility' => 'public',
            'approved_by' => Auth::id() ?? 4809,
        ]);
        $translation->save();

        return redirect()
            ->back()
            ->with('success', 'Tradução publicada: ' . (string)($translation->title ?: $translation->titleid) . '.');
    }

    public function publishAll(Request $request)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $updated = Translation::query()
            ->where('visibility', 'private')
            ->update([
                'visibility' => 'public',
                'approved_by' => Auth::id() ?? 4809,
                'updated_at' => now(),
            ]);

        return redirect()
            ->back()
            ->with('success', $updated > 0
                ? "Publicação em massa concluída: {$updated} tradução(ões) tornadas públicas."
                : 'Nenhuma tradução privada pendente para publicar.');
    }

    public function enqueueB2Import(Request $request)
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'limit' => 'nullable|integer|min:0|max:5000',
            'owner_user_id' => 'nullable|integer|min:1',
        ]);

        $jobId = (string) Str::uuid();
        $limit = (int)($data['limit'] ?? 0);
        $ownerUserId = (int)($data['owner_user_id'] ?? 4809);

        DispatchB2TranslationImportsJob::dispatch(
            jobId: $jobId,
            userId: (int)(Auth::id() ?? 0),
            ownerUserId: $ownerUserId,
            limit: $limit
        )->onQueue('default');

        return response()->json([
            'ok' => true,
            'job_id' => $jobId,
            'title' => 'Importação de traduções B2',
        ]);
    }

    private function autoImportInspectedPackages(string $sourceArchiveName, array $inspection): array
    {
        $summary = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $importedTitleIds = [];

        foreach (($inspection['packages'] ?? []) as $package) {
            $titleId = (string)($package['title_id'] ?? '');
            if ($titleId === '') {
                continue;
            }

            $normalizedArchivePath = (string)data_get(
                $package,
                'normalized_archive_path',
                $inspection['normalized_archive_path'] ?? ''
            );

            if ($normalizedArchivePath === '') {
                Log::warning('translation auto import skipped package without normalized archive', [
                    'title_id' => $titleId,
                    'source_archive_name' => $sourceArchiveName,
                    'package' => $package,
                ]);

                $summary['skipped']++;
                continue;
            }

            $packageInspection = $package + [
                    'archive_type' => $inspection['archive_type'] ?? null,
                ];
            $suggested = $this->importService->buildTranslationSuggestions($titleId, $sourceArchiveName, $packageInspection);
            $result = $this->importService->persistTranslationPackage(
                titleId: $titleId,
                normalizedArchivePath: $normalizedArchivePath,
                sourceArchiveName: $sourceArchiveName,
                inspection: $packageInspection,
                title: (string)($suggested['title'] ?? $titleId),
                description: $suggested['description'] ?? null,
                visibility: (string)($suggested['visibility'] ?? 'private'),
                hasDubbing: (bool)($suggested['has_dubbing'] ?? false),
                buildIds: $this->importService->knownBuildIdsForTitleId($titleId),
                buildLabel: $suggested['build_label'] ?? null,
                compatibilityNotes: $suggested['compat_notes'] ?? null,
            );

            foreach ($summary as $key => $value) {
                $summary[$key] += (int)($result['summary'][$key] ?? 0);
            }

            $importedTitleIds[] = $titleId;
        }

        $importedTitleIds = array_values(array_unique($importedTitleIds));
        $message = count($importedTitleIds) > 1
            ? 'Pacote dividido automaticamente por TitleID e importado: ' . implode(', ', $importedTitleIds) . '.'
            : 'Pacote reempacotado automaticamente e importado para o TitleID ' . ($importedTitleIds[0] ?? '-') . '.';

        return [
            'summary' => $summary,
            'title_ids' => $importedTitleIds,
            'message' => $message,
        ];
    }

    private function applicationBaseUrl(): string
    {
        return rtrim((string)config('app.url'), '/');
    }

    private function applicationRouteUrl(string $name, array $parameters = []): string
    {
        $path = route($name, $parameters, false);

        return $this->applicationBaseUrl() . $path;
    }

    private function translationsUploadBaseUrl(): string
    {
        return rtrim((string)config('app.translations_upload_url', config('app.url')), '/');
    }

    private function translationUploadRouteUrl(string $name, array $parameters = []): string
    {
        $path = route($name, $parameters, false);

        return $this->translationsUploadBaseUrl() . $path;
    }

    private function translationInspectionMessage(array $inspection): string
    {
        $message = match ($inspection['error'] ?? null) {
            'invalid_zip' => 'O arquivo enviado não é um ZIP válido.',
            'invalid_archive' => 'O arquivo enviado não é um arquivo compactado válido.',
            'empty_zip' => 'O arquivo compactado enviado está vazio.',
            'missing_atmosphere_contents' => 'O pacote precisa conter arquivos em atmosphere/contents/<TitleID>/..., contents/<TitleID>/... ou <TitleID>/...',
            'multiple_title_ids' => 'O pacote contém mais de um TitleID em atmosphere/contents.',
            'title_id_mismatch' => 'O TitleID informado não confere com o conteúdo do pacote.',
            'unsupported_archive' => 'O formato enviado foi identificado, mas ainda não é suportado para extração automática.',
            'missing_extractor' => 'O servidor identificou o formato, mas não possui o extrator necessário para processá-lo automaticamente.',
            'archive_extract_failed' => 'Não foi possível extrair o arquivo compactado enviado.',
            'archive_processing_failed' => 'O arquivo foi identificado, mas falhou durante a normalização do pacote.',
            default => 'Não foi possível validar o arquivo enviado.',
        };

        if (in_array(($inspection['error'] ?? null), ['unsupported_archive', 'missing_extractor'], true)
            && !empty($inspection['archive_type'])) {
            $message .= ' Tipo detectado: ' . strtoupper((string)$inspection['archive_type']) . '.';
        }

        return $message;
    }

    private function storeAnalyzedArchive($uploadedFile, array $inspection): array
    {
        $token = (string)Str::uuid();
        $titleId = (string)($inspection['title_id'] ?? '');
        $extension = strtolower((string)$uploadedFile->getClientOriginalExtension());
        $pendingPath = 'translations/pending/' . $token . ($extension !== '' ? '.' . $extension : '');
        $stored = $this->putLocalFileStream($pendingPath, $uploadedFile->getRealPath());

        if (!$stored) {
            $this->cleanupTemporaryPath($inspection['cleanup_path'] ?? null);
            abort(422, 'Falha ao salvar o pacote analisado temporariamente.');
        }

        $analysis = [
            'token' => $token,
            'title_id' => $titleId,
            'source_archive_name' => (string)$uploadedFile->getClientOriginalName(),
            'raw_archive_path' => $pendingPath,
            'inspection' => [
                'ok' => true,
                'title_id' => $titleId,
                'archive_type' => $inspection['archive_type'] ?? null,
                'entry_count' => (int)($inspection['entry_count'] ?? 0),
                'roots' => $inspection['roots'] ?? [],
                'source_root_relative' => $inspection['source_root_relative'] ?? null,
                'source_root_type' => $inspection['source_root_type'] ?? null,
                'sample_files' => $inspection['sample_files'] ?? [],
            ],
            'suggested' => $this->importService->buildTranslationSuggestions(
                $titleId,
                (string)$uploadedFile->getClientOriginalName(),
                $inspection
            ),
        ];

        Cache::put($this->analysisCacheKey($token), $analysis, now()->addHours(2));
        $this->cleanupTemporaryPath($inspection['cleanup_path'] ?? null);

        return $analysis;
    }

    private function resolveAnalysis(?string $token): ?array
    {
        $token = trim((string)$token);
        if ($token === '') {
            return null;
        }

        $analysis = Cache::get($this->analysisCacheKey($token));
        if (!is_array($analysis)) {
            return null;
        }

        $pendingPath = trim((string)(($analysis['raw_archive_path'] ?? '') ?: ($analysis['normalized_archive_path'] ?? '')));
        if ($pendingPath === '' || !Storage::disk('local')->exists($pendingPath)) {
            $this->forgetAnalysis($token);

            return null;
        }

        return $analysis;
    }

    private function forgetAnalysis(?string $token): void
    {
        $token = trim((string)$token);
        if ($token === '') {
            return;
        }

        $analysis = Cache::pull($this->analysisCacheKey($token));
        if (!is_array($analysis)) {
            return;
        }

        foreach (['raw_archive_path', 'normalized_archive_path'] as $pathKey) {
            $pendingPath = trim((string)($analysis[$pathKey] ?? ''));
            if ($pendingPath !== '') {
                Storage::disk('local')->delete($pendingPath);
            }
        }
    }

    private function analysisCacheKey(string $token): string
    {
        return 'translations:analysis:' . $token;
    }

    private function captureFailedTranslationUpload($uploadedFile, array $inspection, string $stage, ?string $debugCopyPath = null): void
    {
        if (!$uploadedFile || !$uploadedFile->isValid()) {
            return;
        }

        try {
            Log::warning('translation upload inspection failed', [
                'stage' => $stage,
                'user_id' => Auth::id() ?? 4809,
                'original_name' => $uploadedFile->getClientOriginalName(),
                'original_extension' => strtolower((string)$uploadedFile->getClientOriginalExtension()),
                'mime_type' => $uploadedFile->getClientMimeType(),
                'size' => $uploadedFile->getSize(),
                'saved_debug_path' => $debugCopyPath,
                'inspection' => $inspection,
            ]);
        } catch (\Throwable $e) {
            Log::warning('translation upload failure capture failed', [
                'stage' => $stage,
                'user_id' => Auth::id() ?? 4809,
                'original_name' => $uploadedFile->getClientOriginalName(),
                'capture_error' => $e->getMessage(),
            ]);
        }
    }

    private function storeDebugTranslationUpload($uploadedFile, string $stage): ?string
    {
        if (!$uploadedFile || !$uploadedFile->isValid()) {
            return null;
        }

        $maxDebugCopyBytes = $this->translationDebugCopyMaxBytes();
        $fileSize = (int)($uploadedFile->getSize() ?? 0);

        if ($maxDebugCopyBytes > 0 && $fileSize > $maxDebugCopyBytes) {
            Log::info('translation upload debug copy skipped', [
                'stage' => $stage,
                'user_id' => Auth::id() ?? 4809,
                'original_name' => $uploadedFile->getClientOriginalName(),
                'size' => $fileSize,
                'max_debug_copy_bytes' => $maxDebugCopyBytes,
            ]);

            return null;
        }

        try {
            $extension = strtolower((string)$uploadedFile->getClientOriginalExtension());
            $storedName = now()->format('YmdHis') . '-' . $stage . '-' . (string)Str::uuid();
            if ($extension !== '') {
                $storedName .= '.' . $extension;
            }

            $diskPath = 'tmp/translation-failures/' . $storedName;
            $stored = $this->putLocalFileStream($diskPath, $uploadedFile->getRealPath());
            if (!$stored) {
                throw new \RuntimeException('Failed to persist debug upload stream.');
            }

            Log::info('translation upload debug copy saved', [
                'stage' => $stage,
                'user_id' => Auth::id() ?? 4809,
                'original_name' => $uploadedFile->getClientOriginalName(),
                'saved_debug_path' => $diskPath,
                'mime_type' => $uploadedFile->getClientMimeType(),
                'size' => $uploadedFile->getSize(),
            ]);

            return $diskPath;
        } catch (\Throwable $e) {
            Log::warning('translation upload debug copy failed', [
                'stage' => $stage,
                'user_id' => Auth::id() ?? 4809,
                'original_name' => $uploadedFile->getClientOriginalName(),
                'capture_error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function translationDebugCopyMaxBytes(): int
    {
        return (int)config('app.translations_debug_copy_max_bytes', 32 * 1024 * 1024);
    }

    private function translationArchiveHashMaxBytes(): int
    {
        return (int)config('app.translations_archive_hash_max_bytes', 64 * 1024 * 1024);
    }
    private function cleanupTemporaryPath(?string $path): void
    {
        $path = trim((string)$path);
        if ($path === '' || $path === '/' || $path === '.') {
            return;
        }

        File::deleteDirectory($path);
    }

    private function putLocalFileStream(string $diskPath, string $sourcePath): bool
    {
        $stream = @fopen($sourcePath, 'rb');
        if ($stream === false) {
            return false;
        }

        try {
            return (bool)Storage::disk('local')->put($diskPath, $stream);
        } finally {
            fclose($stream);
        }
    }

    private function putLocalFileStreamFromPath(string $targetPath, string $sourcePath): bool
    {
        $stream = @fopen($sourcePath, 'rb');
        if ($stream === false) {
            return false;
        }

        $target = @fopen($targetPath, 'wb');
        if ($target === false) {
            fclose($stream);
            return false;
        }

        try {
            stream_copy_to_stream($stream, $target);
            return true;
        } finally {
            fclose($stream);
            fclose($target);
        }
    }

    private function deleteTranslationArchive(string $archivePath): void
    {
        $normalizedPath = ltrim(trim($archivePath), '/');
        if ($normalizedPath === '') {
            return;
        }

        /** @var B2StorageProvider $provider */
        $provider = app(B2StorageProvider::class);
        $provider->deleteFile($normalizedPath);

        Storage::disk('local')->delete($normalizedPath);
    }

    private function resolveTranslationStorageOwner(): ?User
    {
        return nps_resolve_backend_owner_user([], false);
    }

    private function translationsFeatureAvailable(): bool
    {
        $requiredTables = ['translations', 'translation_builds', 'module_builds'];

        try {
            $schemaChecks = collect($requiredTables)
                ->mapWithKeys(fn(string $table) => [$table => Schema::hasTable($table)])
                ->all();

            if (!in_array(false, $schemaChecks, true)) {
                return true;
            }
        } catch (\Throwable $e) {
            Log::warning('translations feature schema check failed', [
                'message' => $e->getMessage(),
            ]);
        }

        try {
            $databaseName = (string)config('database.connections.' . config('database.default') . '.database');
            if ($databaseName === '') {
                return false;
            }

            $rows = DB::select(
                'SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_name IN (?, ?, ?)',
                [$databaseName, ...$requiredTables]
            );

            $foundTables = collect($rows)
                ->map(fn($row) => (string)($row->table_name ?? ''))
                ->filter()
                ->unique()
                ->values()
                ->all();

            return count($foundTables) === count($requiredTables);
        } catch (\Throwable $e) {
            Log::warning('translations feature information_schema check failed', [
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function emptyPaginator(int $perPage, string $pageName): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            collect(),
            0,
            $perPage,
            LengthAwarePaginator::resolveCurrentPage($pageName),
            [
                'path' => request()->url(),
                'pageName' => $pageName,
            ]
        );
    }

    private function parseBuildIds(string $raw): array
    {
        return collect(preg_split('/[\s,;]+/', strtoupper(trim($raw))) ?: [])
            ->map(function ($item) {
                if (preg_match('/([A-F0-9]{16})/', (string)$item, $matches)) {
                    return $matches[1];
                }

                return null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function groupGames($translations)
    {
        $titleIds = $translations
            ->pluck('titleid')
            ->filter()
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
                ->mapWithKeys(fn($game) => [(string)$game->titleid => (string)$game->title]);
        }

        return $translations->groupBy(fn($translation) => $translation->titleid ?: 'unknown')
            ->map(function ($collection, $titleId) use ($gameTitles) {
                $sample = $collection->first();
                return [
                    'titleId' => $titleId,
                    'label' => $gameTitles->get((string)$titleId) ?: ($sample->title ?? $titleId),
                    'translations' => $collection,
                ];
            })
            ->values();
    }
}
