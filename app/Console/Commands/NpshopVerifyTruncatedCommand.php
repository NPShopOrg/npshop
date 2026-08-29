<?php

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Illuminate\Console\Command;

/**
 * Acha NSPs chunkados TRUNCADOS que o npshop:verify-chunks-v3 NÃO pega.
 *
 * O verify-chunks-v3 só compara cada chunk com o manifest.json — mas se o upload
 * truncou, o manifest foi finalizado sobre os dados parciais (file_size/chunk_count
 * menores), então ele passa "OK". Este comando lê o tamanho REAL do NSP direto do
 * header PFS0 (no chunk 0) e compara com a cobertura REAL dos chunks no B2. Pega:
 *   - chunks faltando (upload interrompido),
 *   - chunk do meio undersized/corrompido,
 *   - re-chunk abortado que sobrescreveu o manifest.
 *
 * Uso:
 *   php artisan npshop:verify-truncated [--titleid=<16hex>] [--type=base|update|dlc|all]
 *                                       [--json=<path>] [--limit=N]
 */
class NpshopVerifyTruncatedCommand extends Command
{
    protected $signature = 'npshop:verify-truncated
        {--titleid= : Verifica só este Title ID (pasta)}
        {--type=all  : base | update | dlc | all}
        {--json=     : Escreve a lista de truncados (JSON) neste caminho}
        {--limit=0   : Para após N pastas (0 = ilimitado)}';

    protected $description = 'Acha NSPs chunkados truncados via header PFS0 vs cobertura real (ponto cego do verify-chunks-v3).';

    private const CHUNK = 67108864;

    private S3Client $s3;
    private string $bucket;

    public function handle(): int
    {
        [$this->s3, $this->bucket] = $this->s3();
        $type    = (string) $this->option('type');
        $titleId = strtoupper(trim((string) $this->option('titleid')));
        $limit   = (int) $this->option('limit');

        $prefix = 'games/';
        if ($titleId !== '') {
            $prefix = "games/{$titleId}/";
        }

        // 1. Lista tudo uma vez, agrupa por pasta games/<TID>/<type>/.
        $this->info("Listando {$prefix} ...");
        $folders = []; // folder => ['chunks'=>[idx=>size], 'manifest'=>bool]
        $n = 0;
        $paginator = $this->s3->getPaginator('ListObjectsV2', ['Bucket' => $this->bucket, 'Prefix' => $prefix]);
        foreach ($paginator as $page) {
            foreach ($page['Contents'] ?? [] as $obj) {
                $n++;
                $key = $obj['Key'];
                $parts = explode('/', $key);
                if (count($parts) < 4) continue;
                $folder = "{$parts[0]}/{$parts[1]}/{$parts[2]}/";
                $ptype = $parts[2];
                if ($type !== 'all' && $ptype !== $type) continue;
                if (preg_match('/(\d{6})\.bin$/', $key, $m)) {
                    $folders[$folder]['chunks'][(int) $m[1]] = (int) $obj['Size'];
                } elseif (str_ends_with($key, '/manifest.json')) {
                    $folders[$folder]['manifest'] = true;
                }
            }
        }
        $targets = array_filter($folders, fn ($d) => !empty($d['chunks']) && !empty($d['manifest']));
        $this->line("  {$n} objetos, " . count($targets) . ' pastas com chunks+manifest');

        // 2. Por pasta: header PFS0 (chunk0) -> tamanho real; compara com cobertura.
        $stats = ['OK' => 0, 'TRUNCADO' => 0, 'GAPS' => 0, 'EXTRA' => 0, 'OTHER' => 0, 'ERRO' => 0];
        $broken = [];
        $i = 0;
        foreach ($targets as $folder => $d) {
            if ($limit > 0 && $i >= $limit) break;
            $i++;
            $idxs = array_keys($d['chunks']);
            sort($idxs);
            $actual = array_sum($d['chunks']);
            $maxidx = end($idxs);
            $gaps = 0;
            for ($k = 0; $k <= $maxidx; $k++) if (!isset($d['chunks'][$k])) $gaps++;

            try {
                $body = (string) $this->s3->getObject([
                    'Bucket' => $this->bucket, 'Key' => $folder . '000000.bin', 'Range' => 'bytes=0-65535',
                ])['Body'];
            } catch (\Throwable $e) {
                $stats['ERRO']++;
                continue;
            }
            $true = $this->pfs0TrueSize($body);
            if ($true === null) {
                $stats['OTHER']++;
                continue;
            }
            $exp = intdiv($true + self::CHUNK - 1, self::CHUNK);
            $status = 'OK';
            if ($gaps > 0)                       $status = 'GAPS';
            elseif ($actual < $true || count($idxs) < $exp) $status = 'TRUNCADO';
            elseif ($actual > $true)             $status = 'EXTRA';
            $stats[$status]++;

            if (in_array($status, ['TRUNCADO', 'GAPS'], true)) {
                $p = explode('/', $folder);
                $broken[] = [
                    'tid' => $p[1], 'type' => $p[2], 'folder' => $folder, 'status' => $status,
                    'true_size' => $true, 'actual_bytes' => $actual,
                    'true_gb' => round($true / 1e9, 2), 'actual_gb' => round($actual / 1e9, 2),
                    'chunks' => count($idxs), 'exp_chunks' => $exp,
                    'missing' => max(0, $exp - count($idxs)), 'gaps' => $gaps,
                ];
            }
        }

        // 3. Relatório.
        $this->newLine();
        $this->info('===== RESUMO =====');
        foreach ($stats as $s => $c) $this->line("  {$s}: {$c}");
        if ($broken) {
            usort($broken, fn ($a, $b) => ($b['true_size'] - $b['actual_bytes']) <=> ($a['true_size'] - $a['actual_bytes']));
            $this->newLine();
            $this->warn('===== TRUNCADOS (' . count($broken) . ') =====');
            foreach ($broken as $x) {
                $this->line(sprintf('  %s %-6s true=%sGB actual=%sGB chunks=%d/%d missing=%d gaps=%d',
                    $x['tid'], $x['type'], $x['true_gb'], $x['actual_gb'],
                    $x['chunks'], $x['exp_chunks'], $x['missing'], $x['gaps']));
            }
        }
        $json = trim((string) $this->option('json'));
        if ($json !== '') {
            file_put_contents($json, json_encode($broken, JSON_PRETTY_PRINT));
            $this->info("Lista salva em {$json} (" . count($broken) . ' truncados)');
        }
        return count($broken) > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Lê o tamanho real do NSP do header PFS0 (datastart + fim do último arquivo). */
    private function pfs0TrueSize(string $data): ?int
    {
        if (substr($data, 0, 4) !== 'PFS0') return null;
        $h = unpack('Vcount/Vstsz', substr($data, 4, 8));
        $fcount = $h['count'];
        $ents = 0x10;
        $strtab = $ents + $fcount * 0x18;
        $datastart = $strtab + $h['stsz'];
        if ($datastart > strlen($data) || $fcount <= 0 || $fcount > 4096) return null;
        $maxend = 0;
        for ($k = 0; $k < $fcount; $k++) {
            $o = $ents + $k * 0x18;
            $e = unpack('Poff/Psize', substr($data, $o, 16));
            $end = $e['off'] + $e['size'];
            if ($end > $maxend) $maxend = $end;
        }
        return $datastart + $maxend;
    }

    /** @return array{0:S3Client,1:string} */
    private function s3(): array
    {
        $c = config('filesystems.disks.b2');
        return [
            new S3Client([
                'version'                 => 'latest',
                'region'                  => $c['region'],
                'endpoint'                => $c['endpoint'],
                'use_path_style_endpoint' => true,
                'credentials'             => ['key' => $c['key'], 'secret' => $c['secret']],
            ]),
            $c['bucket'],
        ];
    }
}
