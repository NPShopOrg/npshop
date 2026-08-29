<?php

namespace App\Services\Pipeline;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Chave B2 POR-USER, revogável (rastreabilidade dos uploads do app de colaboração).
 *
 * Minta uma application key do B2 escopada ao prefixo do colaborador (games/) via a
 * B2 NATIVE API (b2_authorize_account -> b2_create_key). Guarda key_id<->user_id em
 * pipeline_b2_keys. Admin revoga (b2_delete_key) -> uploads param na hora, rastreável.
 *
 * Fallback SEGURO: se o mint falhar (master key sem writeKeys, etc.), devolve a chave
 * COMPARTILHADA (comportamento antigo) — nada quebra; só perde a granularidade nesse caso.
 */
class PipelineB2KeyService
{
    private const CAPS = ['listBuckets', 'listFiles', 'readFiles', 'writeFiles', 'deleteFiles'];

    /** Credenciais efetivas para um user (mint on-demand; fallback compartilhado). */
    public function credentialsForUser(User $user): array
    {
        $shared = [
            'key_id'          => config('services.pipeline.b2_key_id'),
            'application_key' => config('services.pipeline.b2_app_key'),
            'bucket_name'     => config('filesystems.disks.b2.bucket'),
            'endpoint'        => config('filesystems.disks.b2.endpoint'),
            'prefix'          => 'games',
            'scope'           => 'shared',
        ];

        $row = DB::table('pipeline_b2_keys')
            ->where('user_id', $user->id)->whereNull('revoked_at')
            ->orderByDesc('id')->first();

        if ($row) {
            DB::table('pipeline_b2_keys')->where('id', $row->id)->update(['last_used_at' => now()]);
            return array_merge($shared, [
                'key_id'          => $row->b2_key_id,
                'application_key' => $row->b2_application_key,
                'prefix'          => $row->prefix,
                'scope'           => 'per-user',
            ]);
        }

        $minted = $this->mint($user);
        return $minted ?? $shared;
    }

    /** Cria uma B2 app key escopada em games/ para o user. null se falhar (usa fallback). */
    public function mint(User $user): ?array
    {
        try {
            $auth = $this->authorize();
            if (!$auth) return null;
            $bucketId = $this->bucketId($auth);
            if (!$bucketId) return null;

            $resp = Http::withHeaders(['Authorization' => $auth['authorizationToken']])
                ->post($auth['apiUrl'] . '/b2api/v3/b2_create_key', [
                    'accountId'      => $auth['accountId'],
                    'capabilities'   => self::CAPS,
                    'keyName'        => 'npshop-pipeline-u' . $user->id,
                    'bucketId'       => $bucketId,
                    'namePrefix'     => 'games/',
                ]);
            if (!$resp->ok()) {
                Log::warning('b2_create_key falhou', ['status' => $resp->status(), 'body' => $resp->body()]);
                return null;
            }
            $d = $resp->json();
            DB::table('pipeline_b2_keys')->insert([
                'user_id'             => $user->id,
                'b2_key_id'           => $d['applicationKeyId'],
                'b2_application_key'  => $d['applicationKey'],   // TODO: cifrar em repouso
                'prefix'              => 'games',
                'created_at'          => now(), 'updated_at' => now(), 'last_used_at' => now(),
            ]);
            return [
                'key_id'          => $d['applicationKeyId'],
                'application_key' => $d['applicationKey'],
                'bucket_name'     => config('filesystems.disks.b2.bucket'),
                'endpoint'        => config('filesystems.disks.b2.endpoint'),
                'prefix'          => 'games',
                'scope'           => 'per-user',
            ];
        } catch (\Throwable $e) {
            Log::warning('mint B2 key exception', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Minta uma chave B2 SCOPED de QUARENTENA p/ uma submission: namePrefix
     * incoming/<uid>/, caps writeFiles+listFiles APENAS (nunca deleteFiles, nunca
     * alcança games/). Retorna [key_id, application_key, bucket, endpoint, prefix] ou null.
     */
    public function mintQuarantine(int $userId): ?array
    {
        try {
            $auth = $this->authorize();
            if (!$auth) return null;
            $bucketId = $this->bucketId($auth);
            if (!$bucketId) return null;
            $prefix = "incoming/{$userId}/";
            $resp = Http::withHeaders(['Authorization' => $auth['authorizationToken']])
                ->post($auth['apiUrl'] . '/b2api/v3/b2_create_key', [
                    'accountId'    => $auth['accountId'],
                    'capabilities' => ['writeFiles', 'listFiles'],
                    'keyName'      => 'npshop-contrib-u' . $userId,
                    'bucketId'     => $bucketId,
                    'namePrefix'   => $prefix,
                ]);
            if (!$resp->ok()) {
                Log::warning('mintQuarantine b2_create_key falhou', ['status' => $resp->status(), 'body' => $resp->body()]);
                return null;
            }
            $d = $resp->json();
            return [
                'key_id'          => $d['applicationKeyId'],
                'application_key' => $d['applicationKey'],
                'bucket'          => config('filesystems.disks.b2.bucket'),
                'endpoint'        => config('filesystems.disks.b2.endpoint'),
                'prefix'          => $prefix,
            ];
        } catch (\Throwable $e) {
            Log::warning('mintQuarantine exception', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /** Revoga uma app key específica (b2_delete_key). */
    public function revokeKeyId(string $keyId): bool
    {
        $auth = $this->authorize();
        if (!$auth || !$keyId) return false;
        try {
            return Http::withHeaders(['Authorization' => $auth['authorizationToken']])
                ->post($auth['apiUrl'] . '/b2api/v3/b2_delete_key', ['applicationKeyId' => $keyId])->ok();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Revoga (b2_delete_key) todas as chaves de um user. Retorna nº revogadas. */
    public function revokeUser(int $userId): int
    {
        $auth = $this->authorize();
        $rows = DB::table('pipeline_b2_keys')->where('user_id', $userId)->whereNull('revoked_at')->get();
        $n = 0;
        foreach ($rows as $r) {
            $ok = false;
            if ($auth) {
                try {
                    $resp = Http::withHeaders(['Authorization' => $auth['authorizationToken']])
                        ->post($auth['apiUrl'] . '/b2api/v3/b2_delete_key',
                               ['applicationKeyId' => $r->b2_key_id]);
                    $ok = $resp->ok();
                } catch (\Throwable) {}
            }
            DB::table('pipeline_b2_keys')->where('id', $r->id)->update(['revoked_at' => now(), 'updated_at' => now()]);
            $n++;
        }
        return $n;
    }

    private function authorize(): ?array
    {
        $keyId = config('services.pipeline.b2_key_id');
        $appKey = config('services.pipeline.b2_app_key');
        if (!$keyId || !$appKey) return null;
        $resp = Http::withBasicAuth($keyId, $appKey)
            ->get('https://api.backblazeb2.com/b2api/v3/b2_authorize_account');
        if (!$resp->ok()) return null;
        $d = $resp->json();
        return [
            'authorizationToken' => $d['authorizationToken'],
            'apiUrl'             => $d['apiInfo']['storageApi']['apiUrl'] ?? $d['apiUrl'] ?? '',
            'accountId'          => $d['accountId'],
        ];
    }

    private function bucketId(array $auth): ?string
    {
        $name = config('filesystems.disks.b2.bucket');
        $resp = Http::withHeaders(['Authorization' => $auth['authorizationToken']])
            ->post($auth['apiUrl'] . '/b2api/v3/b2_list_buckets',
                   ['accountId' => $auth['accountId'], 'bucketName' => $name]);
        if (!$resp->ok()) return null;
        return $resp->json('buckets.0.bucketId');
    }
}
