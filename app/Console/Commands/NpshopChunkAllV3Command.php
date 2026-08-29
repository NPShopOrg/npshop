<?php

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Batch-chunks every Switch NSP in B2 that is > 64 MiB and not yet chunked.
 *
 * Runs npshop:chunk-game-v3 per file.  Idempotent: skips files whose
 * manifest.json already exists in B2.  Only processes Switch console games.
 *
 * Types processed:
 *   base   → manifest key: games/<TID>/base/manifest.json
 *   update → manifest key: games/<BASE_TID>/update/manifest.json   (latest per base)
 *   dlc    → manifest key: games/<BASE_TID>/dlc/<PROGRAM_ID>/manifest.json
 *
 * Usage:
 *   php artisan npshop:chunk-all-v3 [--type=base|update|dlc|all] [--limit=N] [--dry-run]
 */
class NpshopChunkAllV3Command extends Command
{
    protected $signature = 'npshop:chunk-all-v3
        {--type=all         : Which types to process: base, update, dlc, all}
        {--limit=0          : Stop after N files (0 = unlimited)}
        {--dry-run          : List candidates without downloading/uploading}
        {--keep-local       : Keep local chunk files after upload}
        {--chunk-size=67108864 : Chunk size in bytes (default 64 MiB)}
        {--min-size=67108864 : Só fontes MAIORES que isso (bytes). Baixe (ex.: 0) p/ incluir pequenos}
        {--max-size=0        : Só fontes ATÉ isso (bytes, 0 = sem limite). Ex.: 67108864 = só pequenos}
        {--regen-install    : Regenerate install.json for already-chunked games (--install-only per game)}
        {--shards=1          : Total de workers paralelos (sharding por CRC32 do titleid)}
        {--shard=0           : Índice deste worker, 0-based (processa só CRC32(titleid) % shards == shard)}
        {--only=             : Só estes BASE titleids (CSV) — prioriza jogos específicos em paralelo}
        {--delete-source     : Após chunk PERFEITO (e p/ já-chunkados verificados), apaga o NSP fonte do B2}
        {--deep-verify       : Verificação profunda antes de apagar: re-baixa cada chunk e confere SHA-256}
        {--prune-only        : Só verifica+apaga a fonte dos JÁ-chunkados; NÃO chunka jogos novos}';

    protected $description = 'Batch-chunk all Switch NSPs in B2 > 64 MiB (idempotent, skips already-chunked).';

    private S3Client $s3;
    private string $bucket;
    private string $cdnBase = '';
    private int $done = 0;
    private int $skipped = 0;
    private int $failed = 0;
    private int $shard = 0;
    private int $shards = 1;
    private int $deleted = 0;
    private int $freedBytes = 0;

    public function handle(): int
    {
        $type        = strtolower(trim((string) $this->option('type')));
        $limit       = (int) $this->option('limit');
        $dryRun      = (bool) $this->option('dry-run');
        $keepLocal   = (bool) $this->option('keep-local');
        $chunkSize   = (int) $this->option('chunk-size');
        $regenInstall = (bool) $this->option('regen-install');
        $deleteSource = (bool) $this->option('delete-source');
        $deepVerify   = (bool) $this->option('deep-verify');
        $pruneOnly    = (bool) $this->option('prune-only');
        if ($pruneOnly) {
            $deleteSource = true; // prune-only implica apagar a fonte dos já-chunkados
        }
        $minSize     = (int) $this->option('min-size');
        $maxSize     = (int) $this->option('max-size');
        $this->shards = max(1, (int) $this->option('shards'));
        $this->shard  = max(0, min($this->shards - 1, (int) $this->option('shard')));

        if (!in_array($type, ['base', 'update', 'dlc', 'all'], true)) {
            $this->error("--type deve ser base, update, dlc ou all.");
            return self::INVALID;
        }

        if ($this->shards > 1) {
            $this->info("Worker shard {$this->shard}/{$this->shards} (processa só sua fatia por CRC32 do titleid).");
        }

        [$this->s3, $this->bucket] = $this->s3();
        $this->cdnBase = nps_cdn_base_url() . '/';

        if ($dryRun) {
            $this->warn('[DRY-RUN] Nenhum arquivo será baixado ou enviado.');
        }

        if ($type === 'base' || $type === 'all') {
            $this->processType('base', $minSize, $maxSize, $limit, $dryRun, $keepLocal, $chunkSize, $regenInstall, $deleteSource, $deepVerify, $pruneOnly);
            if ($limit > 0 && $this->done >= $limit) {
                goto done;
            }
        }

        if ($type === 'update' || $type === 'all') {
            $this->processType('update', $minSize, $maxSize, $limit, $dryRun, $keepLocal, $chunkSize, $regenInstall, $deleteSource, $deepVerify, $pruneOnly);
            if ($limit > 0 && $this->done >= $limit) {
                goto done;
            }
        }

        if ($type === 'dlc' || $type === 'all') {
            $this->processType('dlc', $minSize, $maxSize, $limit, $dryRun, $keepLocal, $chunkSize, $regenInstall, $deleteSource, $deepVerify, $pruneOnly);
        }

        done:
        $this->info(sprintf(
            'Concluído: feitos=%d ignorados=%d falhas=%d',
            $this->done, $this->skipped, $this->failed
        ));
        if ($deleteSource) {
            $this->info(sprintf(
                'Fontes NSP%s apagadas: %d  (espaço %s: %.2f GiB)',
                $dryRun ? ' (DRY-RUN, nada apagado)' : '',
                $this->deleted,
                $dryRun ? 'que seria liberado' : 'liberado',
                $this->freedBytes / (1024 ** 3)
            ));
        }

        return self::SUCCESS;
    }

    private function processType(
        string $type,
        int    $minSize,
        int    $maxSize,
        int    $limit,
        bool   $dryRun,
        bool   $keepLocal,
        int    $chunkSize,
        bool   $regenInstall = false,
        bool   $deleteSource = false,
        bool   $deepVerify = false,
        bool   $pruneOnly = false
    ): void {
        $this->info("── Tipo: {$type} ──────────────────────────────────────");

        $rows = $this->fetchCandidates($type, $minSize, $maxSize);
        $this->info("  {$rows->count()} candidatos encontrados.");

        foreach ($rows as $row) {
            if ($limit > 0 && $this->done >= $limit) {
                break;
            }

            $manifestKey = $this->manifestKey($type, $row);
            $installKey  = str_replace('manifest.json', 'install.json', $manifestKey);
            $cdnUrl      = $this->cdnBase . ltrim((string) $row->url, '/');
            $titleId     = $this->targetTitleId($type, $row);
            $label       = sprintf('%s  %s  %.0f MiB', $titleId, $type, $row->size_bytes / 1048576);
            $srcKey      = (string) $row->url;          // chave B2 do NSP fonte
            $srcSize     = (int) $row->size_bytes;       // tamanho esperado do NSP

            $hasManifest = $this->manifestExists($manifestKey);

            // Modo --delete-source: já-chunkado → verifica e apaga a fonte (não re-chunka).
            if ($deleteSource && !$regenInstall && $hasManifest) {
                $this->pruneSource($manifestKey, $srcKey, $srcSize, $deepVerify, $dryRun, $label);
                continue;
            }

            // --prune-only: não chunka jogos novos; só limpa os já-chunkados (acima).
            if ($pruneOnly && !$hasManifest) {
                $this->skipped++;
                continue;
            }

            if ($regenInstall) {
                // Regenerate install.json only for already-chunked games.
                if (!$hasManifest) {
                    $this->skipped++;
                    continue;
                }
                if ($dryRun) {
                    $this->line("  [DRY] regen install  {$label}  →  {$installKey}");
                    $this->done++;
                    continue;
                }
                $this->line("  → regen {$label}");
                $args = [
                    'nsp'              => $label,
                    '--source-url'     => $cdnUrl,
                    '--titleid'        => $titleId,
                    '--content-type'   => $type,
                    '--upload'         => true,
                    '--install-only'   => true,
                ];
            } else {
                // Normal mode: skip already-chunked games.
                if ($hasManifest) {
                    $this->skipped++;
                    continue;
                }
                if ($dryRun) {
                    $this->line("  [DRY] {$label}  →  {$manifestKey}");
                    $this->done++;
                    continue;
                }
                $this->line("  → {$label}");
                $args = [
                    'nsp'            => $label,
                    '--source-url'   => $cdnUrl,
                    '--titleid'      => $titleId,
                    '--content-type' => $type,
                    '--chunk-size'   => (string) $chunkSize,
                    '--upload'       => true,
                ];
                if ($keepLocal) {
                    $args['--keep-local'] = true;
                }
            }

            try {
                // Subprocess fresco (NÃO callSilently in-process): a chamada
                // in-process de chunk-game-v3 num loop falha instantâneo (estado
                // compartilhado). Cada jogo roda no seu próprio php artisan.
                $exitCode = $this->runChunkGameV3Process($args);
                if ($exitCode === 0) {
                    $this->line("    ✓ " . ($regenInstall ? $installKey : $manifestKey));
                    $this->done++;
                    // Chunk acabou de ser feito: verifica e apaga a fonte se perfeito.
                    if ($deleteSource && !$regenInstall) {
                        $this->pruneSource($manifestKey, $srcKey, $srcSize, $deepVerify, $dryRun, $label);
                    }
                } else {
                    $this->warn("    ✗ exit={$exitCode}  {$label}");
                    $this->recordFailure($label, "exit={$exitCode}");
                    $this->failed++;
                }
            } catch (\Throwable $e) {
                $this->warn("    ✗ {$label}: " . $e->getMessage());
                $this->recordFailure($label, $e->getMessage());
                $this->failed++;
            }
        }
    }

    /**
     * Roda npshop:chunk-game-v3 num subprocess próprio (php artisan). Converte o
     * array de args (estilo Artisan::call) em args de CLI. Retorna o exit code.
     */
    private function runChunkGameV3Process(array $args): int
    {
        $cli = [PHP_BINARY, base_path('artisan'), 'npshop:chunk-game-v3'];
        // positional 'nsp' primeiro
        if (array_key_exists('nsp', $args)) {
            $cli[] = (string) $args['nsp'];
        }
        foreach ($args as $key => $value) {
            if ($key === 'nsp') {
                continue;
            }
            if ($value === true) {
                $cli[] = $key;                       // flag (--upload, --install-only, --keep-local)
            } elseif ($value !== false && $value !== null) {
                $cli[] = $key . '=' . (string) $value; // opção (--source-url=..., --titleid=...)
            }
        }

        $proc = new Process($cli);
        $proc->setTimeout(null); // downloads grandes podem demorar
        $proc->run();

        return $proc->getExitCode() ?? 1;
    }

    /**
     * Persiste cada falha num log append-only (o tmux é efêmero e o scrollback
     * rola). Linha = timestamp \t label \t motivo. Pra reconferir/retentar depois.
     */
    private function recordFailure(string $label, string $reason): void
    {
        $line = now()->toDateTimeString() . "\t" . trim($label) . "\t" . trim($reason) . "\n";
        @file_put_contents(
            storage_path('logs/chunk_failures.log'),
            $line,
            FILE_APPEND | LOCK_EX
        );
    }

    /**
     * Returns rows with at least: url, size_bytes, titleid/base_title_id/program_id.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function fetchCandidates(string $type, int $minSize, int $maxSize = 0): \Illuminate\Support\Collection
    {
        $rows = match ($type) {
            'base' => DB::table('games')
                ->where('console', 'Switch')
                ->where('is_active', 1)
                ->whereNull('deleted_at')
                ->where('storage_provider', 'b2')
                ->whereNotNull('url')->where('url', '!=', '')
                ->whereRaw('CAST(fileSize AS UNSIGNED) > ?', [$minSize])
                ->when($maxSize > 0, fn ($q) => $q->whereRaw('CAST(fileSize AS UNSIGNED) <= ?', [$maxSize]))
                ->selectRaw('titleid, CAST(fileSize AS UNSIGNED) AS size_bytes, url')
                ->orderBy('titleid')
                ->get()
                ->unique('titleid'),

            'update' => DB::table('game_updates')
                ->join('games', function ($j) {
                    $j->on('game_updates.base_title_id', '=', 'games.titleid')
                      ->where('games.console', 'Switch')
                      ->where('games.is_active', 1)
                      ->whereNull('games.deleted_at');
                })
                ->where('game_updates.storage_provider', 'b2')
                ->whereNotNull('game_updates.url')->where('game_updates.url', '!=', '')
                ->where('game_updates.size_bytes', '>', $minSize)
                ->when($maxSize > 0, fn ($q) => $q->where('game_updates.size_bytes', '<=', $maxSize))
                ->selectRaw('game_updates.base_title_id, game_updates.program_id, game_updates.size_bytes, game_updates.url')
                ->orderBy('game_updates.base_title_id')
                ->orderByDesc('game_updates.version_int')
                ->get()
                ->unique('base_title_id'), // latest version per base title only

            'dlc' => DB::table('game_dlcs')
                ->join('games', function ($j) {
                    $j->on('game_dlcs.base_title_id', '=', 'games.titleid')
                      ->where('games.console', 'Switch')
                      ->where('games.is_active', 1)
                      ->whereNull('games.deleted_at');
                })
                ->where('game_dlcs.storage_provider', 'b2')
                ->whereNotNull('game_dlcs.url')->where('game_dlcs.url', '!=', '')
                ->where('game_dlcs.size_bytes', '>', $minSize)
                ->when($maxSize > 0, fn ($q) => $q->where('game_dlcs.size_bytes', '<=', $maxSize))
                ->selectRaw('game_dlcs.base_title_id, game_dlcs.program_id, game_dlcs.size_bytes, game_dlcs.url')
                ->orderBy('game_dlcs.base_title_id')
                ->get(),

            default => collect(),
        };

        // Filtro --only: só os BASE titleids pedidos (prioriza jogos específicos).
        $only = trim((string) $this->option('only'));
        if ($only !== '') {
            $wanted = collect(explode(',', $only))
                ->map(fn ($t) => strtolower(trim($t)))->filter()->all();
            $baseCol = $type === 'base' ? 'titleid' : 'base_title_id';
            $rows = $rows->filter(function ($r) use ($baseCol, $wanted) {
                return in_array(strtolower(trim((string) ($r->{$baseCol} ?? ''))), $wanted, true);
            })->values();
        }

        // Sharding por CRC32 (PHP crc32 == MySQL CRC32) p/ paralelizar sem corrida.
        if ($this->shards > 1) {
            $col = match ($type) {
                'base' => 'titleid',
                'update' => 'base_title_id',
                'dlc' => 'program_id',
                default => 'titleid',
            };
            $rows = $rows->filter(function ($r) use ($col) {
                $val = strtolower(trim((string) ($r->{$col} ?? '')));
                return $val !== '' && (crc32($val) % $this->shards) === $this->shard;
            })->values();
        }

        return $rows;
    }

    /** B2 key where manifest.json will live. */
    private function manifestKey(string $type, object $row): string
    {
        return match ($type) {
            'base'   => "games/{$row->titleid}/base/manifest.json",
            'update' => "games/{$row->base_title_id}/update/manifest.json",
            // DLC: keyed by the DLC's own program_id so multiple DLCs of the
            // same base can each have their own manifest. The client probes
            // games/<PROGRAM_ID>/dlc/manifest.json (uses DLC TID directly).
            'dlc'    => "games/{$row->program_id}/dlc/manifest.json",
            default  => '',
        };
    }

    /**
     * Title ID to pass to --titleid.
     * - base:   the game's own TID
     * - update: the BASE TID (client probes games/<BASE_TID>/update/manifest.json)
     * - dlc:    the DLC's PROGRAM_ID (client probes games/<PROGRAM_ID>/dlc/manifest.json)
     */
    private function targetTitleId(string $type, object $row): string
    {
        return strtoupper(match ($type) {
            'base'   => $row->titleid,
            'update' => $row->base_title_id,
            'dlc'    => $row->program_id,
            default  => '',
        });
    }

    private function manifestExists(string $key): bool
    {
        try {
            $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $key]);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Tamanho de um objeto no B2 (null = não existe). */
    private function objectSize(string $key): ?int
    {
        try {
            $r = $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $key]);
            return (int) $r['ContentLength'];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Apaga o NSP fonte do B2 SÓ se o conjunto chunkado estiver PERFEITO (anti-perda).
     * Usa o tamanho REAL do NSP fonte (head) como verdade p/ a trava anti-truncamento.
     */
    private function pruneSource(string $manifestKey, string $srcKey, int $srcSize, bool $deep, bool $dryRun, string $label): void
    {
        if ($srcKey === '') {
            return;
        }
        // Idempotente: se a fonte já não existe, nada a fazer.
        $realSize = $this->objectSize($srcKey);
        if ($realSize === null) {
            $this->skipped++;
            return;
        }

        [$ok, $why] = $this->verifyPerfect($manifestKey, $realSize, $deep);
        if (!$ok) {
            $this->warn("    ⚠ NÃO apago (verify falhou: {$why})  {$label}");
            $this->recordFailure($label, "delete-source abortado: {$why}");
            $this->failed++;
            return;
        }

        if ($dryRun) {
            $this->line(sprintf('    [DRY] apagaria fonte %s (%.2f MiB)', $srcKey, $realSize / 1048576));
            $this->deleted++;
            $this->freedBytes += $realSize;
            return;
        }
        try {
            $this->s3->deleteObject(['Bucket' => $this->bucket, 'Key' => $srcKey]);
            $this->line(sprintf('    🗑  fonte apagada %s (%.2f MiB)', $srcKey, $realSize / 1048576));
            $this->deleted++;
            $this->freedBytes += $realSize;
        } catch (\Throwable $e) {
            $this->warn("    ✗ falha ao apagar {$srcKey}: " . $e->getMessage());
            $this->recordFailure($label, 'delete falhou: ' . $e->getMessage());
            $this->failed++;
        }
    }

    /**
     * Verifica se o conjunto chunkado representa fielmente o NSP fonte.
     * @return array{0:bool,1:string} [ok, motivo]
     */
    private function verifyPerfect(string $manifestKey, int $expectedSize, bool $deep): array
    {
        try {
            $body = (string) $this->s3->getObject(['Bucket' => $this->bucket, 'Key' => $manifestKey])['Body'];
        } catch (\Throwable) {
            return [false, 'manifest inacessível'];
        }
        $m = json_decode($body, true);
        if (!is_array($m) || empty($m['chunks'])) {
            return [false, 'manifest inválido'];
        }
        $fileSize = (int) ($m['file_size'] ?? 0);
        if ($expectedSize > 0 && $fileSize !== $expectedSize) {
            return [false, "file_size {$fileSize} != fonte {$expectedSize}"];
        }
        $sum = 0;
        foreach ($m['chunks'] as $c) {
            $sum += (int) ($c['size'] ?? 0);
        }
        if ($sum !== $fileSize) {
            return [false, "soma chunks {$sum} != file_size {$fileSize}"];
        }
        $dir = rtrim(dirname($manifestKey), '/');
        foreach ($m['chunks'] as $c) {
            $name  = (string) ($c['name'] ?? '');
            $csize = (int) ($c['size'] ?? 0);
            if ($name === '') {
                return [false, 'chunk sem nome'];
            }
            $sz = $this->objectSize("{$dir}/{$name}");
            if ($sz === null) {
                return [false, "chunk ausente {$name}"];
            }
            if ($sz !== $csize) {
                return [false, "tamanho chunk {$name} ({$sz}!={$csize})"];
            }
            if ($deep) {
                $got = $this->hashFromCdn($this->cdnBase . $dir . '/' . $name);
                if ($got === null) {
                    return [false, "download falhou {$name}"];
                }
                if ($got !== strtolower((string) ($c['sha256'] ?? ''))) {
                    return [false, "SHA mismatch {$name}"];
                }
            }
        }
        return [true, 'ok'];
    }

    /** Stream do chunk pelo CDN e SHA-256 sem bufferizar o arquivo todo. */
    private function hashFromCdn(string $url): ?string
    {
        $ctx = hash_init('sha256');
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_WRITEFUNCTION  => function ($curl, $data) use ($ctx) {
                hash_update($ctx, $data);
                return strlen($data);
            },
        ]);
        $ok   = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($ok && $http === 200) ? hash_final($ctx) : null;
    }

    /** @return array{0:S3Client,1:string} */
    private function s3(): array
    {
        $c = config('filesystems.disks.b2');
        return [
            new S3Client([
                'version'              => 'latest',
                'region'               => $c['region'],
                'endpoint'             => $c['endpoint'],
                'use_path_style_endpoint' => true,
                'credentials'          => ['key' => $c['key'], 'secret' => $c['secret']],
            ]),
            $c['bucket'],
        ];
    }
}
