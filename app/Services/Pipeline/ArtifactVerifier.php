<?php

namespace App\Services\Pipeline;

use Illuminate\Support\Facades\Storage;

/**
 * Verificação barata de que os artefatos v3 declarados por um cliente estão mesmo
 * no B2 e íntegros — sem baixar nenhum chunk.
 *
 * O que dá pra checar de graça:
 *   1. manifest.json e install.json existem no prefixo;
 *   2. o manifest bate com o que o payload declarou (title id, tamanho, sha256,
 *      nº de chunks) — pega payload mentiroso ou apontando pro prefixo errado;
 *   3. ETag de cada chunk == md5 do manifest. O ETag vem do HEAD/listagem e o B2
 *      o calcula sobre os bytes recebidos, então isso prova o conteúdo sem
 *      transferir nada. Mesmo mecanismo do /api/contrib/complete.
 *
 * O que NÃO dá: validar a cripto do NCA (exigiria ler e decifrar). Por isso este
 * caminho é só pra operador de confiança; contribuidor passa por quarentena +
 * validate-title completo.
 */
class ArtifactVerifier
{
    /**
     * @param  array<string,mixed>  $claim  item de titles[]
     * @return string|null  null = ok; string = motivo da rejeição
     */
    public function verify(string $b2Path, array $claim): ?string
    {
        $b2Path = rtrim($b2Path, '/');
        if ($b2Path === '') {
            return 'b2_path vazio';
        }

        try {
            $disk = Storage::disk('b2');
            if (!$disk->exists("{$b2Path}/manifest.json")) {
                return "manifest.json ausente em {$b2Path}";
            }
            if (!$disk->exists("{$b2Path}/install.json")) {
                return "install.json ausente em {$b2Path}";
            }
            $manifest = json_decode((string) $disk->get("{$b2Path}/manifest.json"), true);
        } catch (\Throwable $e) {
            return 'b2 inacessível: ' . $e->getMessage();
        }

        if (!is_array($manifest) || empty($manifest['chunks'])) {
            return 'manifest.json ilegível ou sem chunks';
        }

        // O manifest é a autoridade sobre o artefato; o payload precisa concordar.
        $mTid = strtoupper(trim((string) ($manifest['titleid'] ?? '')));
        $cTid = strtoupper(trim((string) ($claim['title_id'] ?? '')));
        if ($mTid !== '' && $cTid !== '' && $mTid !== $cTid) {
            return "title_id do payload ({$cTid}) != do manifest ({$mTid})";
        }

        foreach ([
            'file_size'   => 'file_size',
            'file_sha256' => 'file_sha256',
            'chunk_count' => 'chunk_count',
        ] as $claimKey => $manifestKey) {
            $c = $claim[$claimKey] ?? null;
            $m = $manifest[$manifestKey] ?? null;
            if ($c === null || $m === null || $c === '') {
                continue;
            }
            if (is_string($c) ? strcasecmp($c, (string) $m) !== 0 : (int) $c !== (int) $m) {
                return "{$claimKey} do payload ({$c}) != do manifest ({$m})";
            }
        }

        if (count($manifest['chunks']) !== (int) ($manifest['chunk_count'] ?? count($manifest['chunks']))) {
            return 'manifest inconsistente: chunk_count != len(chunks)';
        }

        return $this->verifyEtags($disk, $b2Path, $manifest);
    }

    /** ETag(md5) de cada chunk == manifest.chunks[].md5. null = ok. */
    private function verifyEtags($disk, string $b2Path, array $manifest): ?string
    {
        foreach ($manifest['chunks'] as $c) {
            $name = (string) ($c['name'] ?? '');
            $md5  = strtolower((string) ($c['md5'] ?? ''));
            if ($name === '') {
                return 'manifest com chunk sem name';
            }
            if ($md5 === '') {
                continue; // manifest antigo sem md5 — o sha256 por chunk ainda protege no device
            }

            $etag = $this->etag("{$b2Path}/{$name}");
            if ($etag === null) {
                return "chunk {$name} ausente em {$b2Path}";
            }
            if ($etag !== '' && $etag !== $md5) {
                return "ETag do chunk {$name} != md5 do manifest";
            }
        }

        return null;
    }

    /**
     * ETag de um objeto, via headObject. NÃO usar Storage::getMetadata(): esse
     * método sumiu no Flysystem v3 e lança Error, o que faz TODO chunk parecer
     * ausente e rejeita artefato íntegro. Chunk único no B2 -> ETag = md5 dos bytes.
     *
     * @return string|null  null = objeto inacessível/inexistente
     */
    public function etagFor(string $key): ?string
    {
        return $this->etag($key);
    }

    private function etag(string $key): ?string
    {
        try {
            $c = config('filesystems.disks.b2');
            $s3 = new \Aws\S3\S3Client([
                'version'                 => 'latest',
                'region'                  => $c['region'],
                'endpoint'                => $c['endpoint'],
                'use_path_style_endpoint' => true,
                'credentials'             => ['key' => $c['key'], 'secret' => $c['secret']],
            ]);
            $head = $s3->headObject(['Bucket' => $c['bucket'], 'Key' => ltrim($key, '/')]);
            return strtolower(trim((string) ($head['ETag'] ?? ''), '"'));
        } catch (\Throwable) {
            return null;
        }
    }
}
