<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Services\GameLocalImageCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class BackfillGameAssetsCdn extends Command
{
    protected $signature = 'games:backfill-assets-cdn
        {--chunk=500 : Tamanho do chunk}
        {--only-missing : Só atualiza quando image/banner estiver vazio ou genérico}
        {--urls-only : Apenas grava URL CDN (não tenta fetch/upload)}
        {--queue : Dispatch para queue ao invés de rodar inline}
        {--queue-name=default : Nome da fila}
        {--sleep-ms=0 : Delay entre itens (ms)}
        {--console= : Filtra por console (ex: Switch)}
        {--user-id= : Filtra por user_id}
        {--dry-run : Não grava no banco, só mostra contagens}
    ';

    protected $description = 'Backfill massivo de URLs de image/banner para CDN Bunny (opcionalmente faz fetch/upload do Tinfoil)';

    public function handle(GameLocalImageCache $cache): int
    {
        $chunk = max(50, (int)$this->option('chunk'));
        $onlyMissing = (bool)$this->option('only-missing');
        $urlsOnly = (bool)$this->option('urls-only');
        $useQueue = (bool)$this->option('queue');
        $queueName = (string)$this->option('queue-name');
        $sleepMs = max(0, (int)$this->option('sleep-ms'));
        $console = trim((string)$this->option('console'));
        $userId = $this->option('user-id') !== null ? (int)$this->option('user-id') : null;
        $dryRun = (bool)$this->option('dry-run');

        $this->info("Backfill assets CDN");
        $this->line("chunk={$chunk} only_missing=" . ($onlyMissing ? '1' : '0') . " urls_only=" . ($urlsOnly ? '1' : '0') . " queue=" . ($useQueue ? '1' : '0') . " sleep_ms={$sleepMs}" . ($dryRun ? " DRY_RUN=1" : ""));

        $q = Game::query()
            ->select(['id', 'titleid', 'console', 'image', 'banner'])
            
            ->where('status', 'active')
            ->whereNotNull('titleid')
            ->whereRaw("TRIM(titleid) <> ''");

        if ($console !== '') {
            $q->whereRaw('LOWER(TRIM(console)) = ?', [strtolower($console)]);
        }

        if (!is_null($userId)) {
            $q->where('user_id', $userId);
        }

        // Se quiser limitar só Switch por padrão, descomente:
        // $q->whereRaw('LOWER(TRIM(console)) = ?', ['switch']);

        $total = (clone $q)->count();
        $this->info("Registros candidatos: {$total}");

        $processed = 0;
        $updated = 0;
        $skipped = 0;
        $errors = 0;

        $q->orderBy('id')->chunkById($chunk, function ($rows) use (
            $cache,
            $onlyMissing,
            $urlsOnly,
            $useQueue,
            $queueName,
            $sleepMs,
            $dryRun,
            &$processed,
            &$updated,
            &$skipped,
            &$errors
        ) {
            foreach ($rows as $g) {
                $processed++;

                $titleid = strtoupper(trim((string)$g->titleid));
                if ($titleid === '') {
                    $skipped++;
                    continue;
                }

                // decide se deve atualizar
                if ($onlyMissing) {
                    $img = trim((string)($g->image ?? ''));
                    $ban = trim((string)($g->banner ?? ''));

                    // "genérico" (adapte se você tem helper nps_is_generic_game_image)
                    $isGeneric = function (string $u): bool {
                        $u = strtolower($u);
                        return $u === '' || str_contains($u, 'nogameimage');
                    };

                    if (!$isGeneric($img) && !$isGeneric($ban)) {
                        $skipped++;
                        continue;
                    }
                }

                try {
                    if ($dryRun) {
                        $updated++;
                        continue;
                    }

                    if ($useQueue) {
                        // Se você quiser job: crie um Job simples chamando $cache->propagateForTitleId($titleid)
                        // Exemplo de payload:
                        \App\Jobs\BackfillGameAssetsForTitleIdJob::dispatch($titleid, $urlsOnly)->onQueue($queueName);
                        $updated++;
                    } else {
                        if ($urlsOnly) {
                            // grava só as URLs CDN previsíveis
                            $cache->backfillUrlsOnly($titleid); // você vai adicionar esse método abaixo
                        } else {
                            $cache->propagateForTitleId($titleid);
                        }
                        $updated++;
                    }

                } catch (\Throwable $e) {
                    $errors++;
                    Log::error('Backfill assets CDN failed', [
                        'game_id' => (int)$g->id,
                        'titleid' => $titleid,
                        'error' => $e->getMessage(),
                    ]);
                    $this->error("Fail id={$g->id} titleid={$titleid}: {$e->getMessage()}");
                }

                if ($sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }

                if ($processed % 5000 === 0) {
                    $this->line("Progress: processed={$processed} updated={$updated} skipped={$skipped} errors={$errors}");
                }
            }
        });

        $this->newLine();
        $this->info("Done.");
        $this->line("processed={$processed} updated={$updated} skipped={$skipped} errors={$errors}");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}