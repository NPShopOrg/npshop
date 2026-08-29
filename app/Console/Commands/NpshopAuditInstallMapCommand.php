<?php

namespace App\Console\Commands;

use App\Services\Nsp\ChunkedNspReader;
use App\Services\Nsp\V3InstallMapExtractor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Confere se o install.json publicado descreve os CHUNKS publicados.
 *
 * Por que isso existe: o install.json e os chunks são publicados como artefatos
 * separados. Se um for regerado de outra build da mesma NSP (re-source, conversão
 * pra standard crypto, re-chunk parcial), os dois divergem — e a divergência é
 * INVISÍVEL em qualquer auditoria de metadado, porque o install.json continua
 * perfeitamente autoconsistente: os hashes internos batem, os offsets batem, o
 * content_id bate com o sha256 dos bytes. Só aparece decifrando o CNMT do NSP
 * real e comparando os content ids.
 *
 * O sintoma no console é fatal e mudo: ele lê o CNMT (via chunks), pega o id do
 * Program NCA, procura no manifesto montado a partir do install.json, não acha, e
 * aborta com "InstallNCA: NCA ausente no manifesto" depois de baixar só o meta NCA.
 *
 * A varredura relê o NSP direto dos chunks (ChunkedNspReader = poucos KB de Range
 * requests por título, sem baixar nada grande), reextrai o mapa e compara. Com
 * --fix republica o install.json correto e invalida o cache de 12h que o ticket
 * usa pra embutir o mapa inline (senão o console segue com o mapa velho).
 */
class NpshopAuditInstallMapCommand extends Command
{
    protected $signature = 'npshop:audit-install-map
        {--type=all       : base|update|dlc|all}
        {--fix            : Republica o install.json correto onde divergir}
        {--only=          : Só estes titleids de diretório (CSV)}
        {--limit=0        : Processa no máximo N títulos por tipo (0 = todos)}
        {--shards=1       : Total de workers paralelos (sharding por CRC32 do titleid)}
        {--shard=0        : Índice deste worker, 0-based}
        {--report=        : Grava os divergentes num arquivo (um titleid/tipo por linha)}';

    protected $description = 'Verifica se o install.json publicado corresponde aos chunks publicados (e corrige com --fix).';

    private int $ok = 0;
    private int $skipped = 0;
    private int $divergent = 0;
    private int $fixed = 0;
    private int $failed = 0;
    /** @var string[] */
    private array $report = [];

    public function handle(V3InstallMapExtractor $extractor): int
    {
        $type = strtolower((string) $this->option('type'));
        $types = $type === 'all' ? ['base', 'update', 'dlc'] : [$type];
        foreach ($types as $t) {
            if (!in_array($t, ['base', 'update', 'dlc'], true)) {
                $this->error("--type inválido: {$t}");
                return self::INVALID;
            }
        }

        $fix = (bool) $this->option('fix');
        $limit = (int) $this->option('limit');
        $only = array_filter(array_map(
            fn ($s) => strtoupper(trim($s)),
            explode(',', (string) $this->option('only'))
        ));

        [$s3, $bucket] = $fix ? $this->s3() : [null, null];

        foreach ($types as $t) {
            $tids = $this->publishedDirs($t, $limit, $only);
            $this->info(sprintf('%s: %d títulos', strtoupper($t), $tids->count()));

            foreach ($tids as $tid) {
                $this->inspect($extractor, $t, $tid, $fix, $s3, $bucket);
            }
        }

        $this->newLine();
        $this->info(sprintf(
            'batem=%d  DIVERGENTES=%d  corrigidos=%d  sem chunks=%d  falhas=%d',
            $this->ok, $this->divergent, $this->fixed, $this->skipped, $this->failed
        ));

        $reportPath = (string) $this->option('report');
        if ($reportPath !== '' && $this->report !== []) {
            file_put_contents($reportPath, implode(PHP_EOL, $this->report) . PHP_EOL);
            $this->info("divergentes gravados em {$reportPath}");
        }

        if ($this->divergent > 0 && !$fix) {
            $this->warn('Rode de novo com --fix pra republicar o install.json correto.');
        }

        return $this->failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @param string[] $only */
    private function publishedDirs(string $type, int $limit, array $only)
    {
        $q = match ($type) {
            'base'   => DB::table('games')
                ->whereNull('deleted_at')->where('storage_provider', 'b2')
                ->whereNotNull('chunked_at')
                ->selectRaw('UPPER(TRIM(titleid)) AS tid'),
            'update' => DB::table('game_updates')
                ->where('storage_provider', 'b2')
                ->selectRaw('UPPER(TRIM(base_title_id)) AS tid'),
            'dlc'    => DB::table('game_dlcs')
                ->where('storage_provider', 'b2')
                ->selectRaw('UPPER(TRIM(program_id)) AS tid'),
        };

        $rows = $q->orderBy('tid')->pluck('tid')
            ->filter(fn ($t) => preg_match('/^[0-9A-F]{16}$/', (string) $t) === 1)
            ->unique()->values();

        if ($only !== []) {
            $rows = $rows->filter(fn ($t) => in_array($t, $only, true))->values();
        }

        // Sharding por CRC32 do titleid: cada worker pega uma fatia disjunta, sem
        // corrida e sem precisar coordenar estado entre processos.
        $shards = max(1, (int) $this->option('shards'));
        if ($shards > 1) {
            $shard = max(0, (int) $this->option('shard'));
            $rows = $rows->filter(fn ($t) => (crc32(strtolower($t)) % $shards) === $shard)->values();
        }

        return $limit > 0 ? $rows->take($limit) : $rows;
    }

    private function inspect(
        V3InstallMapExtractor $extractor,
        string $type,
        string $tid,
        bool $fix,
        $s3,
        ?string $bucket
    ): void {
        $baseUrl = $this->cdnBase() . "games/{$tid}/{$type}";

        try {
            $reader = ChunkedNspReader::fromPublishedManifest($baseUrl);
        } catch (\Throwable $e) {
            $this->failed++;
            $this->warn("  {$tid}/{$type}: manifest ilegível — " . $e->getMessage());
            return;
        }
        if ($reader === null) {
            $this->skipped++;   // não chunkado
            return;
        }

        // Mapa REAL, relido dos chunks publicados.
        try {
            $real = $extractor->extract($reader->reader(), $reader->nspSize(), $type);
        } catch (\Throwable $e) {
            $this->failed++;
            $this->warn("  {$tid}/{$type}: extração falhou — " . $e->getMessage());
            return;
        }

        // Mapa PUBLICADO.
        try {
            $resp = Http::timeout(20)->get("{$baseUrl}/install.json");
        } catch (\Throwable $e) {
            $this->failed++;
            $this->warn("  {$tid}/{$type}: install.json inacessível — " . $e->getMessage());
            return;
        }
        $published = $resp->successful() ? $resp->json() : null;

        $realIds = $this->contentIds($real['contents'] ?? []);
        $pubIds  = is_array($published) ? $this->contentIds($published['contents'] ?? []) : [];

        $why = $this->divergence($real, is_array($published) ? $published : null, $realIds, $pubIds);
        if ($why === null) {
            $this->ok++;
            return;
        }

        $this->divergent++;
        $this->report[] = "{$tid}/{$type}";
        $missing = array_values(array_diff($realIds, $pubIds));
        $this->line("  {$tid}/{$type}: DIVERGE ({$why})"
            . ($published === null ? ' (sem install.json publicado)' : '')
            . ($missing !== [] ? ' — console vai pedir ' . implode(',', array_map(
                fn ($i) => substr($i, 0, 12) . '…', $missing)) . ' e não achar' : ''));

        if (!$fix) {
            return;
        }

        // Republica o mapa relido do próprio artefato. title_id/content_type vêm do
        // diretório (autoridade do layout do CDN), não do CNMT — em update o CNMT
        // traz o program id do patch (…800) e o artefato mora sob o tid base.
        $install = array_merge(
            ['version' => 3],
            $real,
            ['title_id' => $tid, 'content_type' => $type]
        );
        $encoded = json_encode($install, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            $this->failed++;
            return;
        }

        try {
            $s3->putObject([
                'Bucket'      => $bucket,
                'Key'         => "games/{$tid}/{$type}/install.json",
                'Body'        => $encoded,
                'ContentType' => 'application/json',
            ]);
            // O ticket embute o install.json inline com cache de 12h e o cliente
            // prefere o inline ao manifest_url — sem invalidar, o fix é invisível.
            Cache::forget('v3:install_json:' . strtolower($tid) . ':' . $type);
            $this->fixed++;
            $this->line("    -> republicado");
        } catch (\Throwable $e) {
            $this->failed++;
            $this->warn("    -> upload falhou: " . $e->getMessage());
        }
    }

    private function cdnBase(): string
    {
        return nps_cdn_base_url() . '/';
    }

    /** @param array<int,array<string,mixed>> $contents @return string[] ordenado */
    /**
     * Por que divergiu — null se o publicado descreve o artefato real.
     *
     * Além dos content ids (que pegam o phantom-delta / NCA ausente), compara os
     * campos que quebram o install de forma igualmente muda:
     *  - rights_id: publicado zerado × NCA titlekey = console tenta a chave errada
     *    (foi assim que o update do Digimon 010062E01FE0C800 quebrou);
     *  - nsp_size: publicado descrevendo outra build/upload truncado.
     * Campo ausente num dos lados não conta como divergência — install.json antigo
     * simplesmente não trazia tudo, e re-publicar o catálogo inteiro por isso seria
     * ruído (e banda) sem defeito.
     *
     * @param  array<string,mixed>       $real
     * @param  array<string,mixed>|null  $published
     * @param  list<string>              $realIds
     * @param  list<string>              $pubIds
     */
    private function divergence(array $real, ?array $published, array $realIds, array $pubIds): ?string
    {
        if ($published === null || $pubIds === []) {
            return 'sem install.json publicado';
        }
        if ($realIds !== $pubIds) {
            return 'content ids';
        }

        $realRights = strtolower(trim((string) ($real['rights_id'] ?? '')));
        $pubRights  = strtolower(trim((string) ($published['rights_id'] ?? '')));
        if ($realRights !== '' && $pubRights !== '' && $realRights !== $pubRights) {
            return "rights_id (publicado={$pubRights} real={$realRights})";
        }

        $realSize = (int) ($real['nsp_size'] ?? 0);
        $pubSize  = (int) ($published['nsp_size'] ?? 0);
        if ($realSize > 0 && $pubSize > 0 && $realSize !== $pubSize) {
            return "nsp_size (publicado={$pubSize} real={$realSize})";
        }

        return null;
    }

    /** @return list<string> */
    private function contentIds(array $contents): array
    {
        $ids = [];
        foreach ($contents as $c) {
            $id = strtolower(trim((string) ($c['content_id'] ?? '')));
            if ($id !== '') {
                $ids[] = $id;
            }
        }
        sort($ids);
        return $ids;
    }

    private function s3(): array
    {
        $c = config('filesystems.disks.b2');
        return [new \Aws\S3\S3Client([
            'version'                 => 'latest',
            'region'                  => $c['region'],
            'endpoint'                => $c['endpoint'],
            'use_path_style_endpoint' => true,
            'credentials'             => ['key' => $c['key'], 'secret' => $c['secret']],
        ]), $c['bucket']];
    }
}
