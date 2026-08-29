<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Audita (e conserta) o campo `title_id` dos install.json publicados no B2.
 *
 * O cliente monta a URL do chunk manifest a partir do title_id do install.json:
 *   <cdn_base>/games/<TITLE_ID>/<content_type>/manifest.json
 * Ou seja: o title_id do JSON TEM que ser igual ao diretório onde o artefato foi
 * publicado, senão o probe 404, o installer cai no NSP legado (deletado pós-chunk,
 * 404 também) e o download morre em "resolvendo" -> "erro".
 *
 * Layout publicado (npshop:chunk-all-v3 -> manifestKey/targetTitleId):
 *   base   -> games/<TITLEID>/base/
 *   update -> games/<BASE_TID>/update/     <- base, NÃO o program id do patch
 *   dlc    -> games/<PROGRAM_ID>/dlc/
 *
 * O bug: NpshopChunkGameV3Command fazia array_merge(['title_id' => $titleId], $map)
 * e o $map (CNMT) sobrescrevia o title_id resolvido. Em update o CNMT traz o
 * program id do patch (…800) — divergindo do diretório. Base e DLC coincidiam.
 */
class NpshopAuditInstallTitleIdCommand extends Command
{
    protected $signature = 'npshop:audit-install-titleid
        {--type=all       : base|update|dlc|all}
        {--fix            : Reescreve e re-sobe os install.json divergentes (sem isso, só audita)}
        {--limit=0        : Processa no máximo N itens (0 = todos)}
        {--concurrency=24 : Requisições HTTP simultâneas ao CDN}';

    protected $description = 'Confere se install.json.title_id bate com o diretório publicado no CDN (e corrige com --fix).';

    private int $ok = 0;
    private int $mismatch = 0;
    private int $missing = 0;
    private int $fixed = 0;
    private int $failed = 0;
    /** @var string[] Divergências que NÃO são o bug do title_id — exigem olhar humano. */
    private array $anomalies = [];

    public function handle(): int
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
        $concurrency = max(1, (int) $this->option('concurrency'));

        [$s3, $bucket] = $fix ? $this->s3() : [null, null];

        foreach ($types as $t) {
            $dirs = $this->publishedDirs($t, $limit);
            $this->info(sprintf('%s: %d títulos no catálogo', strtoupper($t), $dirs->count()));

            foreach ($dirs->chunk($concurrency) as $batch) {
                foreach ($this->fetchMany($batch->all(), $t) as $tid => $body) {
                    $this->inspect($t, $tid, $body, $fix, $s3, $bucket);
                }
            }
        }

        $this->newLine();
        $this->info(sprintf(
            'OK=%d  divergentes=%d  sem install.json=%d  corrigidos=%d  falhas=%d',
            $this->ok, $this->mismatch, $this->missing, $this->fixed, $this->failed
        ));

        if ($this->anomalies !== []) {
            $this->newLine();
            $this->warn(sprintf(
                '%d ANOMALIAS (diretório com conteúdo de outro título — NÃO corrigidas, precisam de re-chunk):',
                count($this->anomalies)
            ));
            foreach ($this->anomalies as $a) {
                $this->line('  ' . $a);
            }
        }

        if ($this->mismatch > count($this->anomalies) && !$fix) {
            $this->warn('Rode de novo com --fix pra reescrever os divergentes.');
        }

        return $this->failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function cdnBase(): string
    {
        return nps_cdn_base_url() . '/';
    }

    /** Diretórios (= title_id esperado no JSON) de cada artefato publicado. */
    private function publishedDirs(string $type, int $limit)
    {
        $q = match ($type) {
            'base'   => DB::table('games')
                ->whereNull('deleted_at')
                ->where('storage_provider', 'b2')
                ->whereNotNull('chunked_at')
                ->selectRaw('UPPER(TRIM(titleid)) AS tid')
                ->orderBy('tid'),
            'update' => DB::table('game_updates')
                ->where('storage_provider', 'b2')
                ->selectRaw('UPPER(TRIM(base_title_id)) AS tid')
                ->orderBy('tid'),
            'dlc'    => DB::table('game_dlcs')
                ->where('storage_provider', 'b2')
                ->selectRaw('UPPER(TRIM(program_id)) AS tid')
                ->orderBy('tid'),
        };

        $rows = $q->pluck('tid')
            ->filter(fn($t) => preg_match('/^[0-9A-F]{16}$/', (string) $t) === 1)
            ->unique()
            ->values();

        return $limit > 0 ? $rows->take($limit) : $rows;
    }

    /** GET paralelo do install.json de vários títulos. Retorna [tid => body|null]. */
    private function fetchMany(array $tids, string $type): array
    {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($tids as $tid) {
            $ch = curl_init($this->cdnBase() . "games/{$tid}/{$type}/install.json");
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$tid] = $ch;
        }

        do {
            curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running);

        $out = [];
        foreach ($handles as $tid => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $body = curl_multi_getcontent($ch);
            $out[$tid] = ($code === 200 && is_string($body) && $body !== '') ? $body : null;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);

        return $out;
    }

    private function inspect(string $type, string $tid, ?string $body, bool $fix, $s3, ?string $bucket): void
    {
        if ($body === null) {
            $this->missing++;
            return;
        }

        $json = json_decode($body, true);
        if (!is_array($json)) {
            $this->failed++;
            $this->warn("  {$tid}/{$type}: install.json ilegível");
            return;
        }

        $current = strtoupper(trim((string) ($json['title_id'] ?? '')));
        if ($current === $tid) {
            $this->ok++;
            return;
        }

        // Divergência SEGURA de corrigir = exatamente o bug do array_merge: artefato
        // de patch publicado sob o tid base, com o CNMT tendo vazado o program id
        // (base ^ 0x800). Qualquer outra divergência significa que o diretório tem
        // conteúdo de OUTRO título (ex.: um NSP de update chunkado dentro de /base/)
        // — reescrever o title_id ali mascararia o problema real em vez de resolver.
        $isPatchIdOfThisDir = $type === 'update'
            && strtolower((string) ($json['content_meta_type'] ?? '')) === 'patch'
            && preg_match('/^[0-9A-F]{16}$/', $current) === 1
            && (hexdec($current) ^ 0x800) === hexdec($tid);

        if (!$isPatchIdOfThisDir) {
            $this->anomalies[] = "{$tid}/{$type}: title_id={$current} meta={$json['content_meta_type']} v=" . ($json['version'] ?? '?');
            $this->line("  {$tid}/{$type}: ANOMALIA — title_id={$current}, content_meta_type={$json['content_meta_type']} (conteúdo de outro título?)");
            return;
        }

        $this->line("  {$tid}/{$type}: title_id={$current} (esperado {$tid})");

        if (!$fix) {
            return;
        }

        // Só o title_id muda. cnmt_b64, contents[], nsp_offset, hashes e ticket
        // ficam intactos — o artefato binário não é tocado.
        $json['title_id'] = $tid;
        $encoded = json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            $this->failed++;
            $this->warn("  {$tid}/{$type}: falha ao serializar");
            return;
        }

        try {
            $s3->putObject([
                'Bucket'      => $bucket,
                'Key'         => "games/{$tid}/{$type}/install.json",
                'Body'        => $encoded,
                'ContentType' => 'application/json',
            ]);
            $this->forgetInstallJsonCache($tid, $type);
            $this->fixed++;
        } catch (\Throwable $e) {
            $this->failed++;
            $this->warn("  {$tid}/{$type}: upload falhou — " . $e->getMessage());
        }
    }

    /**
     * O ticket embute o install.json inline (install_manifest) a partir de um cache
     * de 12h, e o cliente PREFERE esse inline ao manifest_url. Sem invalidar aqui, o
     * console segue recebendo a versão antiga por até 12h e o fix fica invisível.
     * Mesma chave de GameController::fetchV3InstallJson().
     */
    private function forgetInstallJsonCache(string $tid, string $type): void
    {
        Cache::forget('v3:install_json:' . strtolower($tid) . ':' . $type);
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
