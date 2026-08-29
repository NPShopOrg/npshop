<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\Pipeline\PipelineB2KeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * API de CONTRIBUIÇÃO (/api/contrib) — contrato com o NPShopPipeline (docs/CONTRIB_API.md).
 *
 * Filosofia: o CLIENTE faz TODO o trabalho pesado (decode/standardize/chunk v3/install.json)
 * e sobe pra uma QUARENTENA com chave B2 scoped. O SERVIDOR só (1) roda o rule engine de
 * aceitação ANTES de subir 1 byte, e (2) valida os bytes na quarentena e PROMOVE por COPY de
 * keys (games/ = quarentena, byte-idênticos). Nunca re-chunka, re-baixa ou lê prod.keys.
 *
 * Auth: Bearer (sanctum) + X-Pipeline-Secret (igual às rotas /pipeline).
 */
class ContribController extends Controller
{
    private function secretOk(Request $r): bool
    {
        $expected = config('services.pipeline.app_secret');
        return $expected && hash_equals((string) $expected, (string) $r->header('X-Pipeline-Secret'));
    }

    private function contributor(Request $r): ?object
    {
        if (!$this->secretOk($r)) return null;
        return $r->user();
    }

    /**
     * Admin de catálogo (não só super admin): a governança delega o domínio por
     * role/permission (admin.catalog[.manage]), e quem administra o catálogo
     * também contribui pra ele. Sem isso, um admin delegado ouvia "sem permissão".
     */
    private function isCatalogAdmin(object $u): bool
    {
        if (method_exists($u, 'isSuperAdmin') && $u->isSuperAdmin()) return true;

        try {
            if (method_exists($u, 'hasAnyRole') && $u->hasAnyRole(['admin.catalog', 'admin.super'])) return true;
        } catch (\Throwable $e) {
            // Cai nas checagens de permission.
        }

        foreach (['admin.catalog.manage', 'admin.catalog.view'] as $permission) {
            try {
                if (method_exists($u, 'hasPermissionTo') && $u->hasPermissionTo($permission)) return true;
                if (method_exists($u, 'can') && $u->can($permission)) return true;
            } catch (\Throwable $e) {
                continue;
            }
        }

        return false;
    }

    /** GET /api/contrib/me */
    public function me(Request $r): JsonResponse
    {
        $u = $this->contributor($r);
        if (!$u) return response()->json(['error' => 'Forbidden'], 403);

        $isAdmin = $this->isCatalogAdmin($u);
        $banned  = (bool) ($u->contrib_banned ?? false);
        $can     = $isAdmin || (bool) ($u->is_contributor ?? false);
        $used    = (int) DB::table('contrib_submissions')->where('user_id', $u->id)
            ->whereIn('status', ['uploading', 'validating', 'approved'])->sum('size_bytes');

        return response()->json([
            'can_contribute' => $can && !$banned,
            'is_banned'      => $banned,
            'trust_level'    => $isAdmin ? 3 : (int) ($u->trust_level ?? 1),
            // Quota ILIMITADA: contribuição usa recursos do próprio usuário. Mantém
            // quota_bytes como sentinela enorme p/ exes antigos que fazem used<quota,
            // e a flag quota_unlimited p/ o cliente exibir "ilimitado".
            'quota_unlimited' => true,
            'quota_bytes'    => PHP_INT_MAX,
            'used_bytes'     => $used,
            'reason'         => $can ? null : 'Sua conta ainda não tem permissão de contribuir.',
        ]);
    }

    /** GET /api/contrib/submissions */
    public function index(Request $r): JsonResponse
    {
        $u = $this->contributor($r);
        if (!$u) return response()->json(['error' => 'Forbidden'], 403);
        $rows = DB::table('contrib_submissions')->where('user_id', $u->id)
            ->orderByDesc('id')->limit(50)
            ->get(['id', 'titleid', 'content_type', 'status', 'size_bytes', 'reject_reason', 'created_at', 'reviewed_at']);
        return response()->json(['submissions' => $rows]);
    }

    /**
     * POST /api/contrib/submissions — RULE ENGINE (antes de subir 1 byte).
     * 403 não-contribuidor/banido · 409 regra de aceitação · 422 payload/quota.
     */
    public function store(Request $r): JsonResponse
    {
        $u = $this->contributor($r);
        if (!$u) return response()->json(['error' => 'Forbidden'], 403);
        $me = $this->me($r)->getData(true);
        if (!$me['can_contribute']) {
            return response()->json(['message' => $me['reason'] ?? 'Sem permissão de contribuir.'], 403);
        }

        $data = $r->validate([
            'titleid'           => ['required', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'content_type'      => ['required', 'in:base,update,dlc'],
            'version_int'       => ['nullable', 'integer'],
            'size_bytes'        => ['required', 'integer', 'min:1'],
            'content_meta_type' => ['nullable', 'string', 'max:32'],
            'source_filename'   => ['nullable', 'string', 'max:255'],
        ]);
        $tid  = strtoupper($data['titleid']);
        $type = $data['content_type'];
        $ver  = (int) ($data['version_int'] ?? 0);

        // Quota REMOVIDA: contribuição usa recursos do próprio usuário (upload B2
        // direto), então é ILIMITADA. used_bytes segue sendo contabilizado só para
        // estatística/exibição, nunca como portão.

        // Regra de aceitação (409): não gastar 8GB pra ouvir "já existe".
        [$accept, $why] = $this->acceptanceRule($tid, $type, $ver);
        if (!$accept) {
            return response()->json(['message' => $why], 409);
        }

        $svc = app(PipelineB2KeyService::class);
        $trusted = $this->isTrustedContributor($u);

        $sharedCreds = function () use ($svc, $u): array {
            $s = $svc->credentialsForUser($u);
            return [
                'key_id' => $s['key_id'], 'application_key' => $s['application_key'],
                'bucket' => $s['bucket_name'] ?? ($s['bucket'] ?? config('filesystems.disks.b2.bucket')),
                'endpoint' => $s['endpoint'] ?? config('filesystems.disks.b2.endpoint'),
            ];
        };

        if ($trusted) {
            // MODO DIRETO (curador confiável): sobe pro catálogo final games/<tid>/<type>/
            // com a chave compartilhada (escopada em games/). SEM quarentena, SEM
            // promoção por cópia — complete() valida no lugar. quarantine_path VAZIO
            // sinaliza o modo direto p/ complete()/abort().
            $b2 = $sharedCreds();
            $scopedKeyId = null;   // compartilhada — nunca revogar
        } else {
            // Quarentena (não-confiável): chave scoped em incoming/<uid>/ (mais segura);
            // fallback pra compartilhada se o mint falhar.
            $b2 = $svc->mintQuarantine((int) $u->id);
            $scopedKeyId = $b2['key_id'] ?? null;
            if (!$b2) {
                $b2 = $sharedCreds();
                $scopedKeyId = null;
            }
        }

        $id = DB::table('contrib_submissions')->insertGetId([
            'user_id' => $u->id, 'titleid' => $tid, 'content_type' => $type,
            'version_int' => $ver, 'content_meta_type' => $data['content_meta_type'] ?? null,
            'size_bytes' => (int) $data['size_bytes'], 'source_filename' => $data['source_filename'] ?? null,
            'status' => 'uploading', 'quarantine_path' => 'pending',
            'b2_key_id' => $scopedKeyId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Direto = quarantine_path vazio (sobe em games/<tid>/<type>/); senão incoming/<uid>/<id>.
        $quarantine = $trusted ? '' : "incoming/{$u->id}/{$id}";
        DB::table('contrib_submissions')->where('id', $id)->update(['quarantine_path' => $quarantine]);

        return response()->json([
            'id' => (string) $id, 'status' => 'uploading',
            'quarantine_path' => $quarantine,
            'direct' => $trusted,   // cliente: se true, suba direto em games/<tid>/<type>/
            'b2' => [
                'key_id' => $b2['key_id'], 'application_key' => $b2['application_key'],
                'bucket' => $b2['bucket'], 'endpoint' => $b2['endpoint'],
                'expires_at' => now()->addHours(6)->toIso8601String(),
            ],
        ], 201);
    }

    /** Contribuidor confiável (sobe direto pro catálogo, sem quarentena). */
    private function isTrustedContributor(object $u): bool
    {
        $trusted = (array) config('services.pipeline.contrib_trusted_uids', []);
        return in_array((int) ($u->id ?? 0), array_map('intval', $trusted), true);
    }

    /**
     * Apaga um diretório de QUARENTENA no B2 via S3 deleteObjects (o
     * Storage::disk('b2')->deleteDirectory do Flysystem falha silenciosamente no
     * B2 S3-compat — foi o que deixou ~300GB vazando em incoming/). SEGURANÇA:
     * só age em paths incoming/ (nunca vazio/direto, nunca games/).
     */
    private function purgeIncomingDir(?string $qp): void
    {
        $qp = trim((string) $qp);
        if ($qp === '' || !str_starts_with($qp, 'incoming/')) {
            return;
        }
        try {
            $c = (array) config('filesystems.disks.b2');
            $s3 = new \Aws\S3\S3Client([
                'version' => 'latest',
                'region' => $c['region'] ?? 'us-east-005',
                'endpoint' => $c['endpoint'] ?? null,
                'use_path_style_endpoint' => true,
                'credentials' => ['key' => $c['key'] ?? '', 'secret' => $c['secret'] ?? ''],
            ]);
            $bucket = (string) ($c['bucket'] ?? 'npshop');
            $prefix = rtrim($qp, '/') . '/';
            $token = null; $batch = [];
            do {
                $p = ['Bucket' => $bucket, 'Prefix' => $prefix, 'MaxKeys' => 1000];
                if ($token) {
                    $p['ContinuationToken'] = $token;
                }
                $r = $s3->listObjectsV2($p);
                foreach (($r['Contents'] ?? []) as $o) {
                    $batch[] = ['Key' => $o['Key']];
                    if (count($batch) >= 1000) {
                        $s3->deleteObjects(['Bucket' => $bucket, 'Delete' => ['Objects' => $batch, 'Quiet' => true]]);
                        $batch = [];
                    }
                }
                $token = ($r['IsTruncated'] ?? false) ? ($r['NextContinuationToken'] ?? null) : null;
            } while ($token);
            if ($batch) {
                $s3->deleteObjects(['Bucket' => $bucket, 'Delete' => ['Objects' => $batch, 'Quiet' => true]]);
            }
        } catch (\Throwable) {
        }
    }

    /** GET /api/contrib/submissions/{id} — poll */
    public function show(Request $r, string $id): JsonResponse
    {
        $u = $this->contributor($r);
        if (!$u) return response()->json(['error' => 'Forbidden'], 403);
        $s = DB::table('contrib_submissions')->where('id', $id)->where('user_id', $u->id)->first();
        if (!$s) return response()->json(['error' => 'not_found'], 404);
        return response()->json([
            'id' => (string) $s->id, 'status' => $s->status,
            'validation_result' => $s->validation_result ? json_decode($s->validation_result, true) : null,
            'reject_reason' => $s->reject_reason,
            'reviewed_at' => $s->reviewed_at,
        ]);
    }

    /**
     * POST /api/contrib/submissions/{id}/complete — o cliente subiu tudo na quarentena.
     * Servidor VALIDA os objetos no B2 (não este payload) + PROMOVE por copy + registra.
     */
    public function complete(Request $r, string $id): JsonResponse
    {
        $u = $this->contributor($r);
        if (!$u) return response()->json(['error' => 'Forbidden'], 403);
        $s = DB::table('contrib_submissions')->where('id', $id)->where('user_id', $u->id)->first();
        if (!$s) return response()->json(['error' => 'not_found'], 404);
        if ($s->status !== 'uploading') {
            return response()->json(['status' => $s->status, 'message' => 'submission não está em upload']);
        }

        $tid  = strtoupper($s->titleid);
        $type = $s->content_type;
        // Path CANÔNICO: updates são chunkados/servidos sob o BASE tid
        // (games/<BASE>/update/), NÃO o program_id do update. O cliente sobe no path
        // do BASE (correto); o server TEM de validar/promover no MESMO path — senão
        // rejeita "faltam manifest.json/install.json" olhando o dir errado. base =
        // program_id com os 12 bits baixos zerados (limpa o 0x800). base/dlc: inalterado.
        $pathTid = $this->canonicalPathTid($tid, $type);
        // Modo DIRETO (curador confiável): quarantine_path vazio → os bytes já estão
        // no path final games/<pathTid>/<type>/; valida no lugar, sem promoção por cópia.
        $direct = trim((string) $s->quarantine_path) === '';
        $finalBase = "games/{$pathTid}/{$type}";
        $qBase = $direct ? $finalBase : "{$s->quarantine_path}/games/{$pathTid}/{$type}";
        $disk = Storage::disk('b2');

        // 1) Objetos essenciais presentes na quarentena?
        try {
            $hasManifest = $disk->exists("{$qBase}/manifest.json");
            $hasInstall  = $disk->exists("{$qBase}/install.json");
        } catch (\Throwable $e) {
            return $this->reject($s, "erro ao ler quarentena: {$e->getMessage()}");
        }
        if (!$hasManifest || !$hasInstall) {
            return $this->reject($s, "faltam manifest.json/install.json na quarentena ({$qBase})");
        }

        // 2) Re-deriva titleid/version do install.json subido (claim vs bytes). Mismatch => reject.
        try {
            $install = json_decode($disk->get("{$qBase}/install.json"), true) ?: [];
            $manifest = json_decode($disk->get("{$qBase}/manifest.json"), true) ?: [];
        } catch (\Throwable $e) {
            return $this->reject($s, "install/manifest ilegíveis: {$e->getMessage()}");
        }
        $derivedTid = strtoupper((string) ($install['title_id'] ?? ''));
        if ($derivedTid && $derivedTid !== $tid) {
            return $this->reject($s, "titleid divergente: claim={$tid} vs install.json={$derivedTid}");
        }

        // 3) Verificação barata dos bytes: ETag(md5) de cada chunk == manifest.chunks[].md5.
        $etagFail = $this->verifyEtags($disk, $qBase, $manifest);
        if ($etagFail !== null) {
            return $this->reject($s, "integridade: {$etagFail}");
        }

        // 4) Re-checa a regra de aceitação (pode ter mudado durante o upload).
        [$accept, $why] = $this->acceptanceRule($tid, $type, (int) ($install['version'] ?? $s->version_int));
        if (!$accept) {
            return $this->reject($s, $why, 'superseded');
        }

        // 5) PROMOVE por COPY (quarentena → games/). No modo DIRETO já está no lugar.
        if ($direct) {
            $promoted = -1; // já publicado em games/<tid>/<type>/; nada a copiar
        } else {
            $promoted = $this->promote($disk, $qBase, $finalBase);
            if ($promoted < 1) {
                return $this->reject($s, 'promoção falhou (nenhum objeto copiado)');
            }
        }

        // 6) Registra a row (never-replace-validated).
        $this->registerRow($tid, $type, $u->id, (int) ($install['version'] ?? $s->version_int),
                           (int) ($manifest['file_size'] ?? $s->size_bytes), $install['content_meta_type'] ?? null);

        // 7) Libera a quarentena (revoga a chave scoped; objetos expiram por lifecycle).
        if ($s->b2_key_id) app(PipelineB2KeyService::class)->revokeKeyId($s->b2_key_id);
        DB::table('contrib_submissions')->where('id', $id)->update([
            'status' => 'approved', 'validation_result' => json_encode(['promoted' => $promoted, 'etag' => 'ok']),
            'reviewed_at' => now(), 'updated_at' => now(),
        ]);
        \App\Services\Catalog\CatalogCacheVersion::bump();

        return response()->json(['status' => 'approved', 'promoted' => $promoted]);
    }

    /** POST /api/contrib/submissions/{id}/abort — mata + libera quarentena. */
    public function abort(Request $r, string $id): JsonResponse
    {
        $u = $this->contributor($r);
        if (!$u) return response()->json(['error' => 'Forbidden'], 403);
        $s = DB::table('contrib_submissions')->where('id', $id)->where('user_id', $u->id)->first();
        if (!$s) return response()->json(['error' => 'not_found'], 404);
        $this->purgeIncomingDir($s->quarantine_path);
        if ($s->b2_key_id) app(PipelineB2KeyService::class)->revokeKeyId($s->b2_key_id);
        DB::table('contrib_submissions')->where('id', $id)->update([
            'status' => 'rejected', 'reject_reason' => 'abortado pelo cliente',
            'reviewed_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['status' => 'rejected']);
    }

    // ---------------------------------------------------------------- helpers

    /** Regra de aceitação: [aceita?, motivo]. Nunca substitui validado. */
    private function acceptanceRule(string $tid, string $type, int $ver): array
    {
        // Conteúdo MARCADO PRA REPARO deixou de ser "publicado válido": a regra
        // abaixo é justamente o que travava o conserto (o servidor não sabe que o
        // install.json de v196608 está errado e recusa republicar a mesma versão).
        // Marcado => o próximo contribuidor com o jogo repara sozinho, sem
        // endpoint novo e sem gastar CPU da VPS. Ver RepairMarker.
        if (app(\App\Services\Pipeline\RepairMarker::class)->isMarked($tid, $type)) {
            return [true, ''];
        }

        if ($type === 'base') {
            $exists = Game::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])
                ->where('status', 'active')->exists();
            return $exists ? [false, 'Base já validada — não substituímos.'] : [true, ''];
        }
        if ($type === 'update') {
            $best = (int) DB::table('game_updates')->whereRaw('UPPER(TRIM(program_id)) = ?', [$tid])
                ->max('version_int');
            return $ver > $best ? [true, ''] : [false, "Update v{$ver} <= v{$best} já publicado."];
        }
        // dlc
        $has = DB::table('game_dlcs')->whereRaw('UPPER(TRIM(program_id)) = ?', [$tid])->exists();
        return $has ? [false, 'DLC já existe.'] : [true, ''];
    }

    /** ETag(md5) de cada chunk == manifest.chunks[].md5. null=ok, string=erro. */
    private function verifyEtags($disk, string $qBase, array $manifest): ?string
    {
        $chunks = $manifest['chunks'] ?? [];
        foreach ($chunks as $c) {
            $md5 = strtolower((string) ($c['md5'] ?? ''));
            if ($md5 === '') continue; // manifest antigo sem md5 -> pula (sha256 já garante no device)
            // NÃO usar $disk->getMetadata(): sumiu no Flysystem v3 e lança Error, o
            // que fazia TODO chunk parecer ausente e rejeitava submissão íntegra.
            $etag = app(\App\Services\Pipeline\ArtifactVerifier::class)->etagFor("{$qBase}/{$c['name']}");
            if ($etag === null) {
                return "chunk {$c['name']} ausente na quarentena";
            }
            if ($etag && $etag !== $md5) {
                return "ETag do chunk {$c['name']} != md5 do manifest";
            }
        }
        return null;
    }

    /** Copia todos os objetos qBase/* -> destBase/* (server-side, sem re-upload). */
    private function promote($disk, string $qBase, string $destBase): int
    {
        $n = 0;
        foreach ($disk->allFiles($qBase) as $src) {
            $rel = ltrim(substr($src, strlen($qBase)), '/');
            try {
                if ($disk->exists("{$destBase}/{$rel}")) $disk->delete("{$destBase}/{$rel}");
                $disk->copy($src, "{$destBase}/{$rel}");
                $n++;
            } catch (\Throwable) {}
        }
        return $n;
    }

    /**
     * Title id do PATH canônico dos artefatos. Update mora sob o BASE tid
     * (games/<BASE>/update/); base e dlc sob o próprio tid. base = program_id com os
     * 12 bits baixos zerados (update = base + 0x800).
     */
    private function canonicalPathTid(string $tid, string $type): string
    {
        $tid = strtoupper($tid);
        return $type === 'update' ? substr($tid, 0, 13) . '000' : $tid;
    }

    /** Registra base/update/dlc (mesma lógica do finalize, never-replace-validated). */
    private function registerRow(string $tid, string $type, int $userId, int $ver, int $fileSize, ?string $metaType): void
    {
        // url/path apontam pro dir CANÔNICO (update = BASE tid), não o program_id.
        $pathTid = $this->canonicalPathTid($tid, $type);
        $path = "games/{$pathTid}/{$type}/{$tid}.nsp";
        // Artefatos novos por cima: o que estava marcado pra reparo foi consertado.
        $repair = app(\App\Services\Pipeline\RepairMarker::class);
        if ($type === 'base') {
            $g = Game::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])->first();
            if (!$g) {
                $g = new Game();
                $g->user_id = $userId; $g->titleid = $tid; $g->title = $tid; $g->console = 'Switch';
                if (Schema::hasColumn('games', 'shared')) $g->shared = 1;
                $g->status = 'active';
            }
            $g->storage_provider = 'b2';
            foreach (['url' => $path, 'filename' => "{$tid}.nsp", 'drive_file_id' => $path] as $col => $val) {
                if (Schema::hasColumn('games', $col)) $g->{$col} = $val;
            }
            $g->save();
            $repair->clear($tid, $type, 'republicado via /api/contrib');
            return;
        }
        $table = $type === 'update' ? 'game_updates' : 'game_dlcs';
        if (DB::table($table)->whereRaw('UPPER(TRIM(program_id)) = ?', [$tid])->exists()) {
            $upd = ['storage_provider' => 'b2', 'url' => $path, 'drive_file_id' => $path, 'updated_at' => now()];
            // A versão publicada passa a ser a que acabou de subir (inclusive num
            // reparo, em que ela pode ser IGUAL à que já estava registrada).
            if ($type === 'update' && $ver > 0) { $upd['version_int'] = $ver; $upd['version'] = (string) $ver; }
            DB::table($table)->whereRaw('UPPER(TRIM(program_id)) = ?', [$tid])->update($upd);
            $repair->clear($tid, $type, 'republicado via /api/contrib');
            return;
        }
        $base = $type === 'update' ? substr($tid, 0, 13) . '000'
            : sprintf('%016X', (hexdec($tid) & ~0xFFF) - 0x1000);
        $row = [
            'base_title_id' => strtoupper($base), 'program_id' => $tid, 'storage_provider' => 'b2',
            'url' => $path, 'drive_file_id' => $path, 'filename' => "{$tid}.nsp",
            'created_at' => now(), 'updated_at' => now(),
        ];
        if (Schema::hasColumn($table, 'chunked_at')) $row['chunked_at'] = now();
        if (Schema::hasColumn($table, 'size_bytes')) $row['size_bytes'] = $fileSize;
        if (Schema::hasColumn($table, 'fileSize'))   $row['fileSize'] = (string) $fileSize;
        if ($type === 'update') { $row['version_int'] = $ver; $row['version'] = (string) $ver; }
        elseif (Schema::hasColumn($table, 'name'))   $row['name'] = $tid;
        DB::table($table)->insert($row);
        $repair->clear($tid, $type, 'republicado via /api/contrib');
    }

    private function reject(object $s, string $reason, string $status = 'rejected'): JsonResponse
    {
        if ($s->b2_key_id) app(PipelineB2KeyService::class)->revokeKeyId($s->b2_key_id);
        $this->purgeIncomingDir($s->quarantine_path);
        DB::table('contrib_submissions')->where('id', $s->id)->update([
            'status' => $status, 'reject_reason' => $reason, 'reviewed_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['status' => $status, 'reject_reason' => $reason], $status === 'superseded' ? 409 : 422);
    }
}
