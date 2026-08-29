<?php

namespace App\Http\Controllers;

use App\Jobs\ChunkPipelineFilesJob;
use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use App\Services\CheatSlipsService;
use App\Services\SwitchIgdbEnricher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PipelineController extends Controller
{
    public function updateManifest(Request $request): JsonResponse
    {
        if (!$this->authorizePipelineSecret($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        return response()->json([
            'ok' => true,
            'version' => (string) config('services.pipeline.update_version', ''),
            'url' => (string) config('services.pipeline.update_url', ''),
            'sha256' => (string) config('services.pipeline.update_sha256', ''),
            'mandatory' => (bool) config('services.pipeline.update_mandatory', false),
            'min_version' => (string) config('services.pipeline.update_min_version', ''),
            'notes' => (string) config('services.pipeline.update_notes', ''),
            'published_at' => (string) config('services.pipeline.update_published_at', ''),
        ]);
    }

    /**
     * Cadastro direto de títulos já publicados no B2, sem varrer o bucket.
     *
     * O b2-scan é O(bucket): minutos de I/O e CPU da VPS pra registrar um punhado
     * de jogos que o cliente já conhece em detalhe. Aqui o cliente manda os dados
     * prontos (todos derivados do CNMT, não do nome do arquivo) e o cadastro vira
     * O(1) por título.
     *
     * Os dados são um *claim*: ArtifactVerifier confere contra o B2 (existência +
     * manifest × payload + ETag dos chunks) antes de qualquer gravação.
     */
    public function registerTitle(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'manage', 'catalog')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'requested_by'          => ['nullable', 'string', 'max:120'],
            'user_id'               => ['nullable', 'integer'],
            'titles'                => ['required', 'array', 'min:1', 'max:200'],
            'titles.*.title_id'      => ['required', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'titles.*.base_title_id' => ['required', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'titles.*.content_type'  => ['required', 'in:base,update,dlc'],
            'titles.*.b2_path'       => ['required', 'string', 'max:255'],
            'titles.*.version_int'   => ['nullable', 'integer', 'min:0'],
            'titles.*.file_size'     => ['nullable', 'integer', 'min:1'],
            'titles.*.file_sha256'   => ['nullable', 'regex:/^[A-Fa-f0-9]{64}$/'],
            'titles.*.chunk_count'   => ['nullable', 'integer', 'min:1'],
            'titles.*.chunk_size'    => ['nullable', 'integer', 'min:1'],
            'titles.*.display_name'  => ['nullable', 'string', 'max:255'],
            // nacp_name/publisher: nome e editora reais lidos do Control NCA. Usados
            // como semente de melhor qualidade que o nome de release ao criar novos
            // registros (ver TitleRegistrar). Opcionais.
            'titles.*.nacp_name'     => ['nullable', 'string', 'max:255'],
            'titles.*.publisher'     => ['nullable', 'string', 'max:255'],
            // Campos do CNMT aceitos e ignorados no upsert (ficam no install.json,
            // que é a fonte pro device). Declarados pra não caírem no strict.
            'titles.*.content_meta_type'        => ['nullable', 'string', 'max:32'],
            'titles.*.meta_type_raw'            => ['nullable', 'integer'],
            'titles.*.required_system_version'  => ['nullable', 'integer'],
            'titles.*.rights_id'                => ['nullable', 'string', 'max:32'],
            'titles.*.has_ticket'               => ['nullable', 'boolean'],
            'titles.*.meta_content_id'          => ['nullable', 'string', 'max:64'],
            'titles.*.published_at'             => ['nullable', 'string', 'max:40'],
        ]);

        $userId = (int) ($data['user_id'] ?? optional($request->user())->id ?? 15906);
        $registrar = app(\App\Services\Pipeline\TitleRegistrar::class);

        $results = [];
        $touched = false;
        foreach ($data['titles'] as $t) {
            try {
                $r = $registrar->register($t, $userId);
            } catch (\Throwable $e) {
                $r = [
                    'title_id' => strtoupper((string) $t['title_id']),
                    'action'   => 'rejected',
                    'reason'   => $e->getMessage(),
                ];
            }
            if (in_array($r['action'], ['created', 'updated'], true)) {
                $touched = true;
            }
            $results[] = $r;
        }

        // Catálogo versionado: sem o bump o título só apareceria quando o cache expirasse.
        if ($touched) {
            \App\Services\Catalog\CatalogCacheVersion::bump();
        }

        \Illuminate\Support\Facades\Log::info('pipeline_register_title', [
            'requested_by' => (string) ($data['requested_by'] ?? ''),
            'user_id'      => $userId,
            'count'        => count($results),
            'actions'      => array_count_values(array_column($results, 'action')),
        ]);

        return response()->json(['ok' => true, 'results' => $results]);
    }

    /**
     * POST /api/pipeline/report-repair — conteúdo publicado que precisa de reparo.
     *
     * Quando o motor de aceitação responde "já existe / não substituímos", o
     * cliente JÁ decodificou o NSP: comparar a visão dele com o que o B2 publica
     * custa dois GETs de JSON pequeno e nenhum decode extra. O upload cancelado
     * vira auditoria da produção com CPU emprestada do contribuidor.
     *
     * Aqui é REGISTRO, não veredito: relato de cliente é suspeita. Nada sai do ar
     * (derrubar conteúdo por relato é vetor de abuso); a marca só entra na fila
     * humana e destrava a republicação — ver RepairMarker.
     */
    public function reportRepair(Request $request): JsonResponse
    {
        // Qualquer contribuidor pode relatar (o achado nasce do upload recusado
        // DELE), não só admin de catálogo — mas o segredo do app continua valendo.
        if (!$this->authorizePipelineSecret($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        $user = $request->user();
        $isAdmin = $user && $this->authorizePipeline($request, 'manage', 'catalog');
        if (!$user || (!$isAdmin && !($user->is_contributor ?? false)) || ($user->contrib_banned ?? false)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'requested_by'              => ['nullable', 'string', 'max:120'],
            'findings'                  => ['required', 'array', 'min:1', 'max:200'],
            'findings.*.title_id'       => ['required', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'findings.*.content_type'   => ['required', 'in:base,update,dlc'],
            'findings.*.problems'       => ['required', 'array', 'min:1', 'max:20'],
            'findings.*.problems.*'     => ['required', 'string', 'max:500'],
            'findings.*.detected_by'    => ['nullable', 'string', 'max:60'],
            'findings.*.hosted'         => ['nullable', 'array'],
            // Nome/editora reais (Control NCA) p/ a fila de reparo exibir o jogo. Opcionais.
            'findings.*.display_name'   => ['nullable', 'string', 'max:255'],
            'findings.*.publisher'      => ['nullable', 'string', 'max:255'],
        ]);

        $marker = app(\App\Services\Pipeline\RepairMarker::class);
        $results = [];
        foreach ($data['findings'] as $f) {
            try {
                $results[] = $marker->report($f, (int) $user->id);
            } catch (\Throwable $e) {
                $results[] = [
                    'title_id' => strtoupper((string) $f['title_id']),
                    'action'   => 'rejected',
                    'reason'   => $e->getMessage(),
                ];
            }
        }

        $accepted = count(array_filter($results, fn ($r) => $r['action'] === 'accepted'));

        \Illuminate\Support\Facades\Log::info('pipeline_report_repair_batch', [
            'requested_by' => (string) ($data['requested_by'] ?? ''),
            'user_id'      => (int) $user->id,
            'count'        => count($results),
            'actions'      => array_count_values(array_column($results, 'action')),
        ]);

        return response()->json(['ok' => true, 'accepted' => $accepted, 'results' => $results]);
    }

    public function b2Credentials(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'manage', 'infra')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        // Chave POR-USER revogável (mint on-demand); fallback seguro p/ a compartilhada.
        $creds = app(\App\Services\Pipeline\PipelineB2KeyService::class)
            ->credentialsForUser($request->user());
        return response()->json($creds);
    }

    /** Admin revoga (b2_delete_key) as chaves B2 de um colaborador — corta uploads na hora. */
    public function revokeB2(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'manage', 'infra')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $n = app(\App\Services\Pipeline\PipelineB2KeyService::class)->revokeUser((int) $data['user_id']);
        return response()->json(['ok' => true, 'revoked' => $n, 'user_id' => (int) $data['user_id']]);
    }

    /**
     * Finaliza uma contribuição do app: o cliente já subiu chunks + manifest.json +
     * install.json em games/<TID>/<type>. Aqui só CONFIRMAMOS o v3 no B2 e REGISTRAMOS
     * a row (base/update/dlc) SEM substituir conteúdo validado. Zero crypto/streaming.
     */
    public function finalizeUpload(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'manage', 'catalog')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        $data = $request->validate([
            'titleid'      => ['required', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'content_type' => ['required', 'in:base,update,dlc'],
            'base_titleid' => ['required', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'title'        => ['nullable', 'string', 'max:255'],
            'version'      => ['nullable', 'integer'],
            'file_size'    => ['nullable', 'integer'],
        ]);
        $tid  = strtoupper($data['titleid']);
        $base = strtoupper($data['base_titleid']);
        $type = $data['content_type'];
        $rel  = "games/{$tid}/{$type}";

        // 1) v3 presente no B2? (o cliente sobe manifest + install + chunks)
        try {
            $disk  = \Storage::disk('b2');
            $hasV3 = $disk->exists("{$rel}/manifest.json") && $disk->exists("{$rel}/install.json");
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => 'b2_check_failed', 'message' => $e->getMessage()], 500);
        }
        if (!$hasV3) {
            return response()->json(['ok' => false, 'error' => 'missing_v3',
                'message' => "Faltam manifest.json/install.json em {$rel} — suba os chunks antes de finalizar."], 422);
        }

        $userId = (int) optional($request->user())->id;
        $path   = "{$rel}/{$tid}.nsp";

        // 2) BASE -> tabela games (Game model), never-replace-validated.
        if ($type === 'base') {
            $game    = \App\Models\Game::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])->first();
            $created = false;
            if (!$game) {
                $game = new \App\Models\Game();
                $game->user_id = $userId;
                $game->titleid = $tid;
                $game->title   = $data['title'] ?? $tid;
                $game->console = 'Switch';
                if (Schema::hasColumn('games', 'shared')) $game->shared = 1;
                $game->status  = 'active'; // v3 confirmado
                $created = true;
            }
            $game->storage_provider = 'b2';
            foreach (['url' => $path, 'filename' => "{$tid}.nsp", 'drive_file_id' => $path] as $col => $val) {
                if (Schema::hasColumn('games', $col)) $game->{$col} = $val;
            }
            $game->save();
            return response()->json(['ok' => true, 'created' => $created, 'type' => 'base',
                'titleid' => $tid, 'status' => $game->status,
                'message' => $created ? 'Base registrada.' : 'Base já existia (provider atualizado).']);
        }

        // 3) UPDATE/DLC -> game_updates / game_dlcs.
        $table    = $type === 'update' ? 'game_updates' : 'game_dlcs';
        $existing = \DB::table($table)->whereRaw('UPPER(TRIM(program_id)) = ?', [$tid])->first();
        if ($existing) {
            \DB::table($table)->where('id', $existing->id)->update([
                'storage_provider' => 'b2', 'url' => $path, 'drive_file_id' => $path, 'updated_at' => now(),
            ]);
            return response()->json(['ok' => true, 'created' => false, 'type' => $type,
                'titleid' => $tid, 'message' => ucfirst($type) . ' já existia (provider atualizado).']);
        }
        $row = [
            'base_title_id' => $base, 'program_id' => $tid, 'storage_provider' => 'b2',
            'url' => $path, 'drive_file_id' => $path, 'filename' => "{$tid}.nsp",
            'created_at' => now(), 'updated_at' => now(),
        ];
        if (Schema::hasColumn($table, 'chunked_at')) $row['chunked_at'] = now();
        if (!is_null($data['file_size'] ?? null)) {
            if (Schema::hasColumn($table, 'size_bytes')) $row['size_bytes'] = (int) $data['file_size'];
            if (Schema::hasColumn($table, 'fileSize'))   $row['fileSize']   = (string) $data['file_size'];
        }
        if ($type === 'update') {
            $row['version_int'] = (int) ($data['version'] ?? 0);
            $row['version']     = (string) ($data['version'] ?? '0');
        } elseif (Schema::hasColumn($table, 'name')) {
            $row['name'] = $data['title'] ?? $tid;
        }
        \DB::table($table)->insert($row);
        \App\Services\Catalog\CatalogCacheVersion::bump();
        return response()->json(['ok' => true, 'created' => true, 'type' => $type,
            'titleid' => $tid, 'message' => ucfirst($type) . ' registrado.']);
    }

    public function games(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'view', 'catalog')) return response()->json(['error' => 'Forbidden'], 403);
        $q = trim((string) $request->query('query', ''));
        $limit = max(1, min((int) $request->query('limit', 250), 500));
        $offset = max(0, (int) $request->query('offset', 0));
        // Mesma tokenizacao da busca do app (GameSearch): cada palavra casa em AND,
        // sem acento/caixa. O LIKE cru da frase inteira que existia aqui perdia
        // "Digimon Time Stranger" (titulo real tem "Story" no meio). Ver App\Support\GameSearch.
        [$tokenWhere, $params] = \App\Support\GameSearch::rawTokenWhere($q, 'g');
        $where = $tokenWhere !== '' ? "WHERE {$tokenWhere}" : '';
        $total = (int) (DB::selectOne("SELECT COUNT(*) AS total FROM games g {$where}", $params)->total ?? 0);
        $rows = collect(DB::select(""
            . "SELECT g.id, g.titleid, g.title, g.status, g.storage_provider AS provider, g.fileSize, g.image, g.banner, g.updated_at, "
            . "COALESCE(u.cnt, 0) AS updates_count, COALESCE(d.cnt, 0) AS dlcs_count "
            . "FROM games g "
            . "LEFT JOIN (SELECT base_title_id, COUNT(*) cnt FROM game_updates GROUP BY base_title_id) u ON u.base_title_id = g.titleid "
            . "LEFT JOIN (SELECT base_title_id, COUNT(*) cnt FROM game_dlcs GROUP BY base_title_id) d ON d.base_title_id = g.titleid "
            . "{$where} ORDER BY g.updated_at DESC LIMIT {$limit} OFFSET {$offset}", $params))
            ->map(fn ($g) => [
                'id' => $g->id,
                'titleid' => $g->titleid,
                'title' => $g->title,
                'status' => $g->status,
                'provider' => $g->provider,
                'fileSize' => $g->fileSize,
                'image' => $g->image,
                'banner' => $g->banner,
                'updates_count' => (int) $g->updates_count,
                'dlcs_count' => (int) $g->dlcs_count,
                'updated_at' => (string) $g->updated_at,
            ])->values()->all();
        return response()->json(compact('rows', 'total', 'limit', 'offset') + ['query' => $q]);
    }

    public function gameDetails(Request $request, string $titleid): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'view', 'catalog')) return response()->json(['error' => 'Forbidden'], 403);
        $titleid = strtoupper(trim($titleid));
        $g = Game::query()
            ->with(['updates' => fn ($q) => $q->orderByDesc('version_int')->orderBy('program_id'), 'dlcs' => fn ($q) => $q->orderBy('program_id')])
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
            ->first();
        if (!$g) return response()->json(['found' => false, 'titleid' => $titleid]);
        return response()->json([
            'found' => true,
            'game' => [
                'id' => $g->id,
                'titleid' => $g->titleid,
                'title' => $g->title,
                'status' => $g->status,
                'provider' => $g->storage_provider,
                'fileSize' => $g->fileSize,
                'image' => $g->image,
                'banner' => $g->banner,
                'description' => $g->description,
                'updated_at' => optional($g->updated_at)->toDateTimeString(),
            ],
            'updates' => $g->updates->map(fn ($u) => [
                'id' => $u->id,
                'program_id' => $u->program_id,
                'version' => $u->version,
                'version_int' => $u->version_int,
                'provider' => $u->storage_provider,
                'size' => $u->size_bytes,
                'fileSize' => $u->fileSize,
                'path' => $u->url ?: $u->drive_file_id,
                'filename' => $u->filename,
                'updated_at' => optional($u->updated_at)->toDateTimeString(),
            ])->values()->all(),
            'dlcs' => $g->dlcs->map(fn ($d) => [
                'id' => $d->id,
                'program_id' => $d->program_id,
                'name' => $d->name,
                'provider' => $d->storage_provider,
                'size' => $d->size_bytes,
                'fileSize' => $d->fileSize,
                'path' => $d->url ?: $d->drive_file_id,
                'updated_at' => optional($d->updated_at)->toDateTimeString(),
            ])->values()->all(),
        ]);
    }

    public function platformGames(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'view', 'catalog')) return response()->json(['error' => 'Forbidden'], 403);
        $ids = collect(explode(',', (string) $request->query('titleids', '')))
            ->map(fn ($id) => strtoupper(trim($id)))
            ->filter(fn ($id) => preg_match('/^[A-F0-9]{16}$/', $id))
            ->values();
        $query = Game::query();
        if ($ids->isNotEmpty()) $query->whereIn('titleid', $ids->all());
        $rows = $query->get(['titleid', 'title', 'storage_provider', 'status'])
            ->mapWithKeys(fn ($g) => [strtoupper((string) $g->titleid) => [
                'title' => $g->title,
                'provider' => $g->storage_provider,
                'status' => $g->status,
            ]])->all();
        return response()->json($rows);
    }

    public function relinkB2(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'manage', 'catalog')) return response()->json(['error' => 'Forbidden'], 403);
        return response()->json($this->relinkB2Payload((string) $request->input('titleid'), (int) $request->input('user_id', 15906)));
    }

    public function b2Scan(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'manage', 'infra')) return response()->json(['error' => 'Forbidden'], 403);
        Artisan::call('b2:scan', [
            'action' => 'dispatch',
            '--user-id' => (string) (int) $request->input('user_id', 15906),
            '--requested-by' => (string) $request->input('requested_by', 'NPShopPipeline'),
            '--mode' => (string) $request->input('mode', 'only_new'),
            '--strict-metadata' => $request->boolean('strict_metadata') ? '1' : '0',
            '--force-rescan' => $request->boolean('force_rescan', true) ? '1' : '0',
        ]);
        return response()->json(['ok' => true, 'output' => Artisan::output()]);
    }

    /**
     * Dispara o chunking v3 (chunks + manifest.json + install.json) para NSPs que
     * o pipeline acabou de enviar ao B2. Espelha o fluxo pós-upload dos torrents:
     * mantém o NSP inteiro (fallback legado) e gera o layout v3 a partir do CDN.
     * A cripto/keys ficam sempre no servidor (npshop:chunk-game-v3).
     */
    public function chunkV3(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'manage', 'infra')) return response()->json(['error' => 'Forbidden'], 403);

        $data = $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*.type' => ['required', 'in:base,update,dlc'],
            'files.*.base_titleid' => ['required', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'files.*.program_id' => ['required', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'files.*.b2_path' => ['required', 'string', 'max:1024'],
            'files.*.size_bytes' => ['required', 'integer', 'min:0'],
        ]);

        $files = array_map(fn (array $f) => [
            'type' => strtolower((string) $f['type']),
            'base_titleid' => strtoupper((string) $f['base_titleid']),
            'program_id' => strtoupper((string) $f['program_id']),
            'b2_path' => ltrim((string) $f['b2_path'], '/'),
            'size_bytes' => (int) $f['size_bytes'],
        ], $data['files']);

        // Fila default (não 'high'): o chunking faz stream do CDN e pode levar horas,
        // não deve bloquear jobs curtos de alta prioridade (ex.: b2:scan).
        ChunkPipelineFilesJob::dispatch($files, (string) $request->input('requested_by', 'NPShopPipeline'));

        return response()->json(['ok' => true, 'dispatched' => count($files)]);
    }

    public function catalogDashboard(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'view', 'catalog')) return response()->json(['error' => 'Forbidden'], 403);
        $limit = max(1, min((int) $request->query('limit', 40), 250));
        $q = trim((string) $request->query('query', ''));
        $base = Game::query()->where('status', 'active');
        if ($q !== '') $base->where(fn ($qq) => $qq->where('title', 'like', "%{$q}%")->orWhere('titleid', 'like', '%' . strtoupper($q) . '%'));
        $gamesActive = (clone $base)->count();
        $updatesWithoutBase = GameUpdate::query()->whereNotIn('base_title_id', Game::query()->select('titleid'))->count();
        $dlcsWithoutBase = GameDlc::query()->whereNotIn('base_title_id', Game::query()->select('titleid'))->count();
        $missingDbAsset = (clone $base)->where(fn ($x) => $x->whereNull('image')->orWhere('image', '')->orWhereNull('banner')->orWhere('banner', ''))->count();
        $missingStorageRefs = collect()
            ->merge(Game::query()->where(fn ($x) => $x->whereNull('url')->orWhere('url', ''))->limit($limit)->get(['titleid', 'title'])->map(fn ($g) => ['type' => 'base', 'titleid' => $g->titleid, 'title' => $g->title]))
            ->merge(GameUpdate::query()->where(fn ($x) => $x->whereNull('url')->orWhere('url', ''))->limit($limit)->get(['base_title_id', 'program_id'])->map(fn ($u) => ['type' => 'update', 'titleid' => $u->program_id, 'base_title_id' => $u->base_title_id]))
            ->merge(GameDlc::query()->where(fn ($x) => $x->whereNull('url')->orWhere('url', ''))->limit($limit)->get(['base_title_id', 'program_id'])->map(fn ($d) => ['type' => 'dlc', 'titleid' => $d->program_id, 'base_title_id' => $d->base_title_id]))
            ->take($limit)->values()->all();
        return response()->json([
            'ok' => true,
            'host' => gethostname() ?: php_uname('n'),
            'summary' => [
                'games_active' => $gamesActive,
                'updates_without_base' => $updatesWithoutBase,
                'dlcs_without_base' => $dlcsWithoutBase,
                'games_missing_db_asset' => $missingDbAsset,
            ],
            'issues' => [
                'missing_bucket_images' => [],
                'bucket_only_titleids' => [],
                'missing_storage_refs' => $missingStorageRefs,
            ],
            'bucket' => ['checked_roots' => 0, 'bucket_only_titleids' => []],
        ]);
    }

    public function action(Request $request): JsonResponse
    {
        $action = Str::of((string) $request->input('action'))->trim()->lower()->toString();
        $requiredDomain = in_array($action, ['import', 'sanitize-cheats'], true) ? 'infra' : 'catalog';
        if (!$this->authorizePipeline($request, 'manage', $requiredDomain)) return response()->json(['error' => 'Forbidden'], 403);
        $titleid = strtoupper(trim((string) $request->input('titleid', '')));
        $userId = (int) $request->input('user_id', 15906);
        if ($action === 'import') return $this->b2Scan($request);
        if ($action === 'relink') return response()->json($this->relinkB2Payload($titleid, $userId));
        if ($action === 'sync-assets') {
            $args = ['--games-only' => true, '--force' => true];
            if ($titleid !== '') $args['--titleid'] = [$titleid];
            Artisan::call('assets:sync-complete', $args);
            return response()->json(['ok' => true, 'output' => Artisan::output(), 'titleid' => $titleid]);
        }
        if ($action === 'enrich-igdb') {
            return response()->json(app(SwitchIgdbEnricher::class)->enrichByTitleId($titleid));
        }
        if ($action === 'get-mm-url' || $action === 'import-mm') {
            return response()->json($this->fetchMm($titleid));
        }
        if ($action === 'mark-missing') {
            return response()->json(['ok' => true, 'titleid' => $titleid, 'status' => 'noted']);
        }
        if ($action === 'sanitize-cheats') {
            Artisan::call('switch-cheats:sanitize', ['--skip-db-text' => true, '--skip-local-cleanup' => true]);
            return response()->json(['ok' => true, 'output' => Artisan::output()]);
        }
        return response()->json(['ok' => false, 'error' => 'Acao desconhecida'], 422);
    }

    public function uploadImage(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'manage', 'catalog')) return response()->json(['error' => 'Forbidden'], 403);
        $data = $request->validate([
            'titleid' => ['required', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'type' => ['required', 'in:image,banner,icon'],
            'file' => ['required', 'file', 'max:12288'],
        ]);
        $titleid = strtoupper($data['titleid']);
        $type = $data['type'] === 'icon' ? 'image' : $data['type'];
        $game = Game::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])->firstOrFail();
        $ext = strtolower($request->file('file')->getClientOriginalExtension() ?: 'jpg');
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) $ext = 'jpg';
        $path = $request->file('file')->storeAs('pipeline-assets/' . $titleid, $type . '.' . $ext, 'public');
        $game->{$type} = '/storage/' . ltrim($path, '/');
        $game->save();
        return response()->json(['ok' => true, 'titleid' => $titleid, 'type' => $type, 'path' => $game->{$type}]);
    }

    public function vpsStatus(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'view', 'infra')) return response()->json(['error' => 'Forbidden'], 403);
        return response()->json([
            'ok' => true,
            'host' => gethostname() ?: php_uname('n'),
            'generated_at' => time(),
            'uptime_seconds' => $this->uptimeSeconds(),
            'load' => function_exists('sys_getloadavg') ? sys_getloadavg() : [],
            'memory' => $this->memoryPayload(),
            'disk_app' => $this->diskPayload(base_path()),
            'disk_root' => $this->diskPayload('/'),
        ]);
    }

    public function cheatslipsSync(Request $request): JsonResponse
    {
        if (!$this->authorizePipeline($request, 'manage', 'catalog')) return response()->json(['error' => 'Forbidden'], 403);
        $titleid = strtoupper(trim((string) $request->input('titleid', '')));
        $token = trim((string) $request->input('token', ''));
        if (!preg_match('/^[A-F0-9]{16}$/', $titleid)) return response()->json(['ok' => false, 'error' => 'TitleID invalido'], 422);
        if ($token === '') return response()->json(['ok' => false, 'error' => 'Token CheatSlips ausente'], 422);
        config(['switch-cheats.cheatslips.api_token' => $token]);
        return response()->json(app(CheatSlipsService::class)->syncCheatsForTitleId($titleid));
    }

    /**
     * Serve o prod.keys ao cliente autorizado (contribuidor/super admin).
     *
     * Material sensível: só sobre HTTPS + Bearer + X-Pipeline-Secret, com gate de
     * versão e auditoria. TODAS as respostas de erro são text/plain com o status
     * correto — nunca 200-com-HTML, pois o cliente valida o corpo e descartaria.
     * O CONTEÚDO das chaves nunca é logado.
     */
    public function prodKeys(Request $request)
    {
        $plain = fn (string $body, int $status) => response($body, $status)
            ->header('Content-Type', 'text/plain; charset=utf-8');

        // Bearer + secret + papel (hoje: super admin; amanhã, o papel contributor).
        if (!$this->authorizePipeline($request, 'manage', 'catalog')) {
            return $plain("forbidden\n", 403);
        }

        // Gate de versão: cliente abaixo do mínimo (ou sem header) = desatualizado.
        if (!$this->pipelineVersionAllowed($request)) {
            return $plain("client outdated: update NPShopPipeline to continue\n", 426);
        }

        $path = (string) (config('services.pipeline.prod_keys_path')
            ?: config('nsp-manifests.keys_path'));

        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return $plain("prod.keys unavailable on server\n", 404);
        }

        $contents = @file_get_contents($path);
        if ($contents === false || trim($contents) === '') {
            return $plain("prod.keys unavailable on server\n", 404);
        }

        // Auditoria: quem baixou e quando. NUNCA o conteúdo das chaves.
        try {
            \App\Models\AdminActionLog::create([
                'user_id' => (int) optional($request->user())->id,
                'action' => 'pipeline.prod-keys.download',
                'domain' => 'catalog',
                'target' => 'prod.keys',
                'summary' => 'Download de prod.keys pelo NPShopPipeline',
                'context' => [
                    'pipeline_version' => (string) $request->header('X-Pipeline-Version', ''),
                    'ip' => $request->ip(),
                    'bytes' => strlen($contents),
                ],
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('prod-keys audit log failed', ['error' => $e->getMessage()]);
        }

        // ETag para revalidação barata (opcional no contrato). Nunca expõe o conteúdo.
        $etag = '"' . sha1($contents) . '"';
        if (trim((string) $request->header('If-None-Match')) === $etag) {
            return response('', 304)->header('ETag', $etag);
        }

        return response($contents, 200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Cache-Control', 'private, no-store')
            ->header('ETag', $etag);
    }

    /**
     * O cliente precisa estar em/acima do min_version configurado.
     * Header ausente = build antigo => bloqueado.
     */
    private function pipelineVersionAllowed(Request $request): bool
    {
        $min = trim((string) config('services.pipeline.update_min_version', ''));
        if ($min === '') {
            return true; // sem mínimo configurado => não gate por versão
        }

        $client = trim((string) $request->header('X-Pipeline-Version', ''));
        if ($client === '') {
            return false;
        }

        return version_compare($client, $min, '>=');
    }

    private function authorizePipelineSecret(Request $request): bool
    {
        $expected = config('services.pipeline.app_secret');
        return $expected && hash_equals((string) $expected, (string) $request->header('X-Pipeline-Secret'));
    }

    private function authorizePipeline(Request $request, string $ability = 'view', string $domain = 'catalog'): bool
    {
        if (!$this->authorizePipelineSecret($request)) {
            return false;
        }

        $user = $request->user();
        if (!$user) {
            return false;
        }

        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }

        $domain = trim($domain) ?: 'catalog';
        $ability = trim($ability) ?: 'view';
        $permission = "admin.{$domain}.{$ability}";
        $roles = ['admin.' . $domain, 'admin.super'];

        try {
            if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($roles)) {
                return true;
            }
        } catch (\Throwable $e) {
            // Fall through to permission checks.
        }

        foreach ([$permission, "admin.{$domain}.manage"] as $candidate) {
            try {
                if (method_exists($user, 'hasPermissionTo') && $user->hasPermissionTo($candidate)) {
                    return true;
                }
                if (method_exists($user, 'can') && $user->can($candidate)) {
                    return true;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return false;
    }

    private function relinkB2Payload(string $titleid, int $userId): array
    {
        $titleid = strtoupper(trim($titleid));
        if (!preg_match('/^[A-F0-9]{16}$/', $titleid)) return ['ok' => false, 'error' => 'TitleID invalido'];
        $baseid = substr($titleid, 0, 13) . '000';
        $suffix = substr($titleid, -3);
        if ($suffix === '000') {
            $type = 'base';
            $path = "games/{$baseid}/base/{$titleid}.nsp";
            $record = Game::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$baseid])->first() ?: new Game(['titleid' => $baseid]);
            $record->user_id = $record->user_id ?: $userId;
            $record->title = $record->title ?: $baseid;
            $record->console = $record->console ?: 'Switch';
            $record->shared = 1;
            $record->status = $record->status ?: 'active';
        } elseif ($suffix === '800') {
            $type = 'update';
            $path = "games/{$baseid}/updates/{$titleid}/{$titleid}.nsp";
            $record = GameUpdate::query()->whereRaw('UPPER(TRIM(program_id)) = ?', [$titleid])->first() ?: new GameUpdate(['base_title_id' => $baseid, 'program_id' => $titleid]);
            if (Schema::hasColumn('game_updates', 'filename')) $record->filename = "{$titleid}.nsp";
        } else {
            $type = 'dlc';
            $path = "games/{$baseid}/dlcs/{$titleid}/{$titleid}.nsp";
            $record = GameDlc::query()->whereRaw('UPPER(TRIM(program_id)) = ?', [$titleid])->first() ?: new GameDlc(['base_title_id' => $baseid, 'program_id' => $titleid]);
        }
        $record->storage_provider = 'b2';
        if (Schema::hasColumn($record->getTable(), 'url')) $record->url = $path;
        if (Schema::hasColumn($record->getTable(), 'drive_file_id')) $record->drive_file_id = $path;
        if (Schema::hasColumn($record->getTable(), 'filename') && empty($record->filename)) $record->filename = "{$titleid}.nsp";
        $record->save();
        return ['ok' => true, 'type' => $type, 'titleid' => $titleid, 'baseid' => $baseid, 'path' => $path, 'id' => $record->id];
    }

    private function fetchMm(string $titleid): array
    {
        if (!preg_match('/^[A-F0-9]{16}$/', $titleid)) return ['ok' => false, 'error' => 'TitleID invalido'];
        $resp = Http::timeout(20)->withHeaders(['User-Agent' => 'MonkeiFoil/2.4.2', 'Accept' => 'application/json'])->get("https://api.nlib.cc/nx/{$titleid}/");
        if (!$resp->successful()) return ['ok' => false, 'error' => 'mm_api_failed', 'status' => $resp->status()];
        $data = $resp->json();
        if (!is_array($data)) return ['ok' => false, 'error' => 'Resposta invalida da nlib.cc'];
        $data['ok'] = true;
        return $data;
    }

    private function memoryPayload(): array
    {
        $values = [];
        foreach (@file('/proc/meminfo') ?: [] as $line) {
            if (preg_match('/^([A-Za-z_()]+):\s+(\d+)/', $line, $m)) $values[$m[1]] = ((int) $m[2]) * 1024;
        }
        $total = $values['MemTotal'] ?? 0;
        $available = $values['MemAvailable'] ?? 0;
        $used = max($total - $available, 0);
        return ['total' => $total, 'available' => $available, 'used' => $used, 'percent' => $total > 0 ? round(($used / $total) * 100, 1) : null];
    }

    private function diskPayload(string $path): array
    {
        $total = @disk_total_space($path) ?: 0;
        $free = @disk_free_space($path) ?: 0;
        $used = max($total - $free, 0);
        return ['path' => $path, 'total' => $total, 'free' => $free, 'used' => $used, 'percent' => $total > 0 ? round(($used / $total) * 100, 1) : null];
    }

    private function uptimeSeconds(): ?int
    {
        $raw = @file_get_contents('/proc/uptime');
        return $raw === false ? null : (int) floor((float) explode(' ', trim($raw))[0]);
    }
}
