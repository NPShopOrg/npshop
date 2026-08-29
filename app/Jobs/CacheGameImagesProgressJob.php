<?php

namespace App\Jobs;

use App\Jobs\Concerns\JobProgress;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CacheGameImagesProgressJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, JobProgress;

    public int $timeout = 14400;
    public int $tries = 1;

    public function __construct(
        public string $jobId,
        public int $ownerId,
        public bool $onlyMissing = true,
        public bool $force = false
    ) {
    }

    public function handle(): void
    {
        $ids = DB::table('games')
            ->selectRaw('DISTINCT UPPER(TRIM(titleid)) as titleid')
            ->whereNotNull('titleid')
            ->whereRaw("UPPER(TRIM(titleid)) REGEXP '^[0-9A-F]{16}$'")
            ->orderBy('titleid')
            ->pluck('titleid')
            ->values();

        $total = $ids->count();
        $this->initProgress($this->jobId, $total, 'running', $this->ownerId);
        $this->updateProgress($this->jobId, [
            'operation' => 'cache_game_images',
            'operation_label' => 'Cacheando imagens de jogos',
            'current' => $total > 0 ? 'Preparando lote...' : 'Nenhum jogo encontrado.',
        ]);

        if ($total === 0) {
            $this->finishProgress($this->jobId, ['current' => 'Nenhum jogo encontrado para cache.']);
            return;
        }

        $processed = 0;
        $ok = 0;
        $err = 0;

        try {
            foreach ($ids as $id) {
                if ($this->isJobCanceled($this->jobId)) {
                    return;
                }

                $params = [
                    '--titleid' => $id,
                    '--onlyStored' => true,
                ];
                if ($this->force) {
                    $params['--force'] = true;
                } elseif ($this->onlyMissing) {
                    $params['--only-missing'] = true;
                }

                $exitCode = Artisan::call('games:cache-images', $params);
                $output = trim((string) Artisan::output());

                $processed++;
                if ($exitCode === 0) {
                    $ok++;
                    $this->pushLog("{$id} processado no cache de imagens.");
                    if ($output !== '') {
                        $this->pushLog(mb_substr(str_replace(["\r", "\n"], ' ', $output), 0, 180));
                    }
                } else {
                    $err++;
                    $this->pushError("{$id}: falha ao executar cache ({$exitCode}).");
                }

                $this->updateProgress($this->jobId, [
                    'processed' => $processed,
                    'ok' => $ok,
                    'err' => $err,
                    'current' => $id,
                ]);
            }

            $this->finishProgress($this->jobId, [
                'processed' => $processed,
                'ok' => $ok,
                'err' => $err,
                'current' => 'Cache de jogos concluído.',
            ]);
        } catch (\Throwable $e) {
            Log::error('CacheGameImagesProgressJob failed', [
                'job_id' => $this->jobId,
                'message' => $e->getMessage(),
            ]);
            $this->failProgress($this->jobId, $e);
        }
    }

    private function pushLog(string $message): void
    {
        $state = Cache::get($this->getJobKey($this->jobId), []);
        $logs = array_slice(array_merge($state['logs'] ?? [], [$message]), -12);
        $this->updateProgress($this->jobId, ['logs' => $logs]);
    }

    private function pushError(string $message): void
    {
        $state = Cache::get($this->getJobKey($this->jobId), []);
        $errors = array_slice(array_merge($state['errors'] ?? [], [$message]), -12);
        $logs = array_slice(array_merge($state['logs'] ?? [], ["ERRO: {$message}"]), -12);
        $this->updateProgress($this->jobId, ['errors' => $errors, 'logs' => $logs]);
    }
}
