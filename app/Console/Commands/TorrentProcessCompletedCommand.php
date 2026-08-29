<?php

namespace App\Console\Commands;

use App\Jobs\Torrents\TorrentCompletedJob;
use App\Models\Torrent;
use App\Services\Torrent\TorrentResourceGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TorrentProcessCompletedCommand extends Command
{
    protected $signature   = 'torrent:process-completed {--force : Ignora a guarda de recursos nesta execucao}';
    protected $description = 'Enfileira torrents concluídos para upload B2 e biblioteca';

    public function handle(TorrentResourceGuard $resourceGuard): int
    {
        ini_set('memory_limit', $resourceGuard->processingMemoryLimit());

        $globalKey = 'torrent:complete:processing:global';
        $hbKey = 'torrent:complete:processing:heartbeat';
        $globalLock = Cache::lock($globalKey, 7200);
        if (!$globalLock->get()) {
            // Recuperação de lock stale: um crash/OOM pula o finally e deixa o
            // lock preso por até 2h, travando TODO o pipeline. Se o heartbeat do
            // run anterior está velho (>20min), assume que morreu, libera e segue.
            $hb = Cache::get($hbKey);
            $stale = !$hb || now()->diffInMinutes(\Illuminate\Support\Carbon::parse($hb)) >= 20;
            if (!$stale) {
                $this->line('Outro processamento de torrent ja esta rodando, aguardando proxima janela.');
                return self::SUCCESS;
            }
            Cache::lock($globalKey)->forceRelease();
            $globalLock = Cache::lock($globalKey, 7200);
            if (!$globalLock->get()) {
                $this->line('Nao foi possivel adquirir o lock global apos liberar stale.');
                return self::SUCCESS;
            }
            $this->warn('Lock global stale liberado (heartbeat velho); retomando processamento.');
            Log::warning('TorrentProcessCompletedCommand: lock global stale liberado', ['last_heartbeat' => $hb]);
        }
        Cache::put($hbKey, now()->toIso8601String(), 7200);

        try {
            $maxPerRun = max(1, (int) env('TORRENT_PROCESS_MAX_PER_RUN', 3));
            $force = (bool) $this->option('force');
            $pending = Torrent::where('status', Torrent::STATUS_COMPLETED)
                ->orderBy('updated_at')
                ->limit($maxPerRun)
                ->get();

            if ($pending->isEmpty()) {
                return self::SUCCESS;
            }

            $guard = $force ? ['ok' => true] : $resourceGuard->check();
            if (!($guard['ok'] ?? false)) {
                $reason = (string) ($guard['reason'] ?? 'Aguardando recursos para processar torrent.');
                $this->warn($reason);
                Log::info('TorrentProcessCompletedCommand deferred by resource guard', [
                    'reason' => $reason,
                    'retry_seconds' => $resourceGuard->retrySeconds(),
                ]);
                return self::SUCCESS;
            }

            foreach ($pending as $torrent) {
                Cache::put($hbKey, now()->toIso8601String(), 7200); // heartbeat: run vivo
                $lockKey = 'torrent:complete:processing:' . $torrent->id;

                // Só processa se não há outra instância rodando para este torrent.
                $lock = Cache::lock($lockKey, 7200);
                if (!$lock->get()) {
                    $this->line("torrent:{$torrent->id} ja esta sendo processado, pulando.");
                    continue;
                }

                $queuedKey = 'torrent:complete:queued:' . $torrent->id;
                if (!Cache::add($queuedKey, now()->toIso8601String(), 21600)) {
                    $lock->release();
                    continue;
                }

                try {
                    $queue = (string) config('services.torrent.b2_queue', 'torrent-b2');
                    TorrentCompletedJob::dispatch($torrent->id)->onQueue($queue);
                    $this->info("Torrent enfileirado:{$torrent->id} - {$torrent->name} [{$queue}]");
                    Log::info('TorrentCompletedJob dispatched', [
                        'torrent_id' => $torrent->id,
                        'queue' => $queue,
                    ]);
                } catch (\Throwable $e) {
                    Cache::forget($queuedKey);
                    $this->error("Falha ao enfileirar torrent:{$torrent->id} - " . $e->getMessage());
                    Log::error('TorrentProcessCompletedCommand: dispatch failed', [
                        'torrent_id' => $torrent->id,
                        'error' => $e->getMessage(),
                    ]);
                } finally {
                    $lock->release();
                }
            }
        } finally {
            $globalLock->release();
        }

        return self::SUCCESS;
    }
}
