<?php

namespace App\Console\Commands;

use App\Models\Game;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repara updates chunkados no DIRETÓRIO ERRADO.
 *
 * Convenção correta (o servidor SEMPRE resolve o ticket de update por aqui):
 *   base   -> games/<BASE_TID>/base/
 *   update -> games/<BASE_TID>/update/     <-- usa o titleid BASE, não o program id
 *   dlc    -> games/<DLC_TID>/dlc/
 *
 * Chunks antigos (pré-convenção) foram publicados em games/<PROGRAM_ID>/update/.
 * Como o servidor procura em games/<BASE_TID>/update/ e lá está vazio -> 404 ->
 * o NRO cai no NSP legado (já apagado) -> 404 -> loop "Resolvendo/erro".
 *
 * Este comando reloca os artefatos server-side no B2 (CopyObject/UploadPartCopy —
 * ZERO bytes pela VPS) do dir do program id para o dir do base, corrigindo o
 * title_id/titleid embutido no install.json e no manifest.json.
 */
class RepairInvertedUpdateChunksCommand extends Command
{
    protected $signature = 'nps:repair-inverted-update
        {program? : program_id (…800) do update a corrigir; omita com --all/--scan}
        {--scan : só reporta updates invertidos (base ausente, program presente), sem corrigir}
        {--all : corrige TODOS os invertidos encontrados no scan}
        {--cleanup : apaga a cópia órfã no dir do program id após relocação bem-sucedida}
        {--cleanup-orphans : varre TODOS os updates e apaga dirs games/<program>/update/ órfãos (base-canônico já existe)}
        {--dry-run : mostra o que faria sem escrever no B2}';

    protected $description = 'Reloca updates chunkados no diretório errado (program id -> base id) via cópia server-side B2';

    private \Aws\S3\S3Client $s3;
    private string $bucket;

    public function handle(): int
    {
        $c = (array) config('filesystems.disks.b2');
        $this->s3 = new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => $c['region'] ?? 'us-east-005',
            'endpoint' => $c['endpoint'] ?? null,
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => $c['key'] ?? '', 'secret' => $c['secret'] ?? ''],
        ]);
        $this->bucket = (string) ($c['bucket'] ?? 'npshop');

        $dry = (bool) $this->option('dry-run');

        if ($this->option('cleanup-orphans')) {
            return $this->cleanupOrphans($dry);
        }

        if ($this->option('scan') || $this->option('all')) {
            return $this->scanAndMaybeFix((bool) $this->option('all'), $dry);
        }

        $program = strtoupper(trim((string) $this->argument('program')));
        if ($program === '') {
            $this->error('Informe o program_id, ou use --scan / --all.');
            return self::INVALID;
        }

        $row = DB::table('game_updates')->where('program_id', $program)->first();
        if (!$row) {
            $this->error("game_updates não tem program_id={$program}");
            return self::FAILURE;
        }

        return $this->fixOne(strtoupper((string)$row->base_title_id), $program, $dry) ? self::SUCCESS : self::FAILURE;
    }

    private function scanAndMaybeFix(bool $fix, bool $dry): int
    {
        $updates = DB::table('game_updates')
            ->where('storage_provider', 'b2')
            ->where('version_int', '>', 0)
            ->get(['base_title_id', 'program_id']);

        $this->info("Escaneando {$updates->count()} updates (base ausente + program presente = invertido)...");
        $bar = $this->output->createProgressBar($updates->count());
        $bar->start();

        $inverted = [];
        foreach ($updates as $u) {
            $base = strtoupper((string)$u->base_title_id);
            $prog = strtoupper((string)$u->program_id);
            if (!$this->exists($this->dir($base) . 'install.json') && $this->exists($this->dir($prog) . 'install.json')) {
                $inverted[] = [$base, $prog];
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine(2);

        if (empty($inverted)) {
            $this->info('Nenhum update invertido encontrado. ✓');
            return self::SUCCESS;
        }

        $this->warn(count($inverted) . ' update(s) invertido(s):');
        foreach ($inverted as [$base, $prog]) {
            $this->line("  base={$base}  program={$prog}");
        }

        if (!$fix) {
            $this->newLine();
            $this->info('Rode com --all para corrigir todos (ou passe um program_id específico).');
            return self::SUCCESS;
        }

        $ok = 0;
        foreach ($inverted as [$base, $prog]) {
            if ($this->fixOne($base, $prog, $dry)) {
                $ok++;
            }
        }
        $this->newLine();
        $this->info(($dry ? '[dry-run] ' : '') . "Corrigidos: {$ok}/" . count($inverted));
        return self::SUCCESS;
    }

    private function fixOne(string $base, string $program, bool $dry): bool
    {
        $srcDir = $this->dir($program);
        $dstDir = $this->dir($base);

        $this->newLine();
        $this->info("Relocando update: {$srcDir}  ->  {$dstDir}");

        // Sanidade: origem tem install.json, destino ainda não.
        if (!$this->exists($srcDir . 'install.json')) {
            $this->error("  origem sem install.json ({$srcDir}) — nada a relocar.");
            return false;
        }
        if ($this->exists($dstDir . 'install.json')) {
            $this->warn("  destino já tem install.json ({$dstDir}) — já parece corrigido; pulando.");
            return false;
        }

        // Enumera todos os objetos do dir de origem.
        $keys = $this->listKeys($srcDir);
        if (empty($keys)) {
            $this->error("  nenhum objeto em {$srcDir}");
            return false;
        }
        $this->line('  objetos na origem: ' . count($keys));

        $jsonNames = ['install.json', 'manifest.json'];
        $copied = 0;
        $rewritten = 0;

        foreach ($keys as $key) {
            $name = basename($key);
            $dstKey = $dstDir . $name;

            if (in_array($name, $jsonNames, true)) {
                // Reescreve title_id/titleid -> base e sobe no destino.
                $body = $this->get($key);
                $data = json_decode($body, true);
                if (is_array($data)) {
                    if (array_key_exists('title_id', $data)) {
                        $data['title_id'] = $base;
                    }
                    if (array_key_exists('titleid', $data)) {
                        $data['titleid'] = $base;
                    }
                    $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
                if ($dry) {
                    $this->line("  [dry] reescreve+sobe {$name} (title_id->{$base})");
                } else {
                    $this->s3->putObject([
                        'Bucket' => $this->bucket,
                        'Key' => $dstKey,
                        'Body' => $body,
                        'ContentType' => 'application/json',
                    ]);
                }
                $rewritten++;
            } else {
                // Chunk (ou outro binário): cópia server-side direta.
                if ($dry) {
                    // silencioso; só conta
                } else {
                    $this->s3->copyObject([
                        'Bucket' => $this->bucket,
                        'Key' => $dstKey,
                        'CopySource' => $this->bucket . '/' . $key,
                    ]);
                }
                $copied++;
            }
        }

        $this->line("  chunks copiados: {$copied} | jsons reescritos: {$rewritten}");

        if ($dry) {
            $this->info('  [dry-run] ok (nada escrito).');
            return true;
        }

        // Verificação: destino agora responde.
        if (!$this->exists($dstDir . 'install.json') || !$this->exists($dstDir . 'manifest.json')) {
            $this->error('  ✖ verificação falhou: destino ainda sem install.json/manifest.json');
            return false;
        }

        // Flag de consistência na games row.
        $affected = Game::query()->where('titleid', $base)->update(['update_chunked_at' => now()]);
        $this->line("  games.update_chunked_at set ({$affected} row)");

        if ($this->option('cleanup')) {
            foreach ($keys as $key) {
                $this->s3->deleteObject(['Bucket' => $this->bucket, 'Key' => $key]);
            }
            $this->line('  cópia órfã removida (' . count($keys) . ' objetos)');
        }

        $this->info('  ✓ relocado e verificado.');
        return true;
    }

    /**
     * Apaga dirs games/<program>/update/ órfãos — sobras das relocações rodadas
     * sem --cleanup. Só apaga se o canônico (base) JÁ existe (relocação completa):
     * um update NUNCA deve morar sob o program id, então program-dir + base-dir
     * presentes = órfão seguro de remover.
     */
    private function cleanupOrphans(bool $dry): int
    {
        $updates = DB::table('game_updates')
            ->where('storage_provider', 'b2')
            ->where('version_int', '>', 0)
            ->get(['base_title_id', 'program_id']);

        $this->info("Varrendo {$updates->count()} updates por dirs program-id órfãos...");
        $bar = $this->output->createProgressBar($updates->count());
        $bar->start();

        $orphans = 0;
        $deleted = 0;
        foreach ($updates as $u) {
            $base = strtoupper((string) $u->base_title_id);
            $prog = strtoupper((string) $u->program_id);
            $progDir = $this->dir($prog);

            if (!$this->exists($progDir . 'install.json')) {
                $bar->advance();
                continue;
            }
            // Segurança CRÍTICA: só remove se o canônico (base) está DEFINITIVAMENTE
            // presente. Usa checagem ESTRITA (esgotou retries = false) — nunca apagar
            // a única cópia por um falso-positivo de throttling.
            if (!$this->existsStrict($this->dir($base) . 'install.json')) {
                $this->newLine();
                $this->warn("  PULANDO {$prog}: base-canônico não confirmado (invertido ativo ou throttling) — rode --all antes");
                $bar->advance();
                continue;
            }

            $orphans++;
            $keys = $this->listKeys($progDir);
            if ($dry) {
                $this->newLine();
                $this->line("  [dry] apagaria órfão {$progDir} (" . count($keys) . ' objetos)');
                $bar->advance();
                continue;
            }
            foreach ($keys as $key) {
                $this->s3->deleteObject(['Bucket' => $this->bucket, 'Key' => $key]);
            }
            $deleted += count($keys);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info(($dry ? '[dry-run] ' : '') . "Órfãos: {$orphans} | objetos apagados: {$deleted}");
        return self::SUCCESS;
    }

    private function dir(string $tid): string
    {
        return "games/{$tid}/update/";
    }

    /**
     * headObject com retry/backoff. Só um 404 REAL = ausente; throttling (503
     * SlowDown), 5xx e erros de rede retentam — senão o scan tem falso-negativo
     * e "perde" invertidos aleatoriamente sob carga (milhares de heads rápidos).
     */
    private function exists(string $key): bool
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            try {
                $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $key]);
                return true;
            } catch (\Aws\S3\Exception\S3Exception $e) {
                $status = (int) $e->getStatusCode();
                if ($status === 404) {
                    return false; // ausência definitiva
                }
                usleep((int) ((2 ** $attempt) * 120000)); // 0.12,0.24,0.48,0.96,1.92s
            } catch (\Throwable) {
                usleep((int) ((2 ** $attempt) * 120000));
            }
        }
        // Esgotou retries sem 404 definitivo: assume presente (conservador —
        // evita relocação espúria; fixOne ainda guarda contra fonte ausente).
        return true;
    }

    /**
     * Variante ESTRITA: só retorna true num HEAD 200 REAL. Throttling/erro após
     * retries = false. Usar quando um falso-positivo causaria DELEÇÃO indevida
     * (cleanup) — melhor pular que apagar a única cópia.
     */
    private function existsStrict(string $key): bool
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            try {
                $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $key]);
                return true;
            } catch (\Aws\S3\Exception\S3Exception $e) {
                if ((int) $e->getStatusCode() === 404) {
                    return false;
                }
                usleep((int) ((2 ** $attempt) * 120000));
            } catch (\Throwable) {
                usleep((int) ((2 ** $attempt) * 120000));
            }
        }
        return false; // não confirmou = trata como ausente (seguro p/ deleção)
    }

    private function get(string $key): string
    {
        $r = $this->s3->getObject(['Bucket' => $this->bucket, 'Key' => $key]);
        return (string) $r['Body'];
    }

    /** @return string[] */
    private function listKeys(string $prefix): array
    {
        $keys = [];
        $token = null;
        do {
            $params = ['Bucket' => $this->bucket, 'Prefix' => $prefix];
            if ($token) {
                $params['ContinuationToken'] = $token;
            }
            $res = $this->s3->listObjectsV2($params);
            foreach (($res['Contents'] ?? []) as $obj) {
                $keys[] = (string) $obj['Key'];
            }
            $token = ($res['IsTruncated'] ?? false) ? ($res['NextContinuationToken'] ?? null) : null;
        } while ($token);

        return $keys;
    }
}
