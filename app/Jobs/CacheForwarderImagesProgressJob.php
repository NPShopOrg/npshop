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

class CacheForwarderImagesProgressJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, JobProgress;

    public int $timeout = 7200;
    public int $tries = 1;

    public function __construct(
        public string $jobId,
        public int $ownerId,
        public bool $onlyMissing = true,
        public bool $force = false,
        public int $limit = 0
    ) {
    }

    public function handle(): void
    {
        $query = DB::table('forwarders')
            ->select(['id'])
            ->whereNotNull('icon_url')
            ->where('icon_url', '!=', '')
            ->whereRaw('id REGEXP ?', ['^[0-9A-Fa-f]{16}$'])
            ->orderBy('id');

        if ($this->limit > 0) {
            $query->limit($this->limit);
        }

        $ids = $query->pluck('id')->map(fn ($id) => strtoupper(trim((string) $id)))->values();
        $total = $ids->count();

        $this->initProgress($this->jobId, $total, 'running', $this->ownerId);
        $this->updateProgress($this->jobId, [
            'operation' => 'cache_forwarder_images',
            'operation_label' => 'Cacheando imagens de forwarders',
            'current' => $total > 0 ? 'Preparando lote...' : 'Nenhum forwarder encontrado.',
            'skip' => 0,
        ]);

        if ($total === 0) {
            $this->finishProgress($this->jobId, ['current' => 'Nenhum forwarder encontrado para cache.']);
            return;
        }

        $processed = 0;
        $ok = 0;
        $err = 0;
        $skip = 0;

        try {
            foreach ($ids as $id) {
                if ($this->isJobCanceled($this->jobId)) {
                    return;
                }

                $params = ['--id' => $id];
                if ($this->force) {
                    $params['--force'] = true;
                } elseif ($this->onlyMissing) {
                    $params['--only-missing'] = true;
                }

                $exitCode = Artisan::call('forwarders:cache-images', $params);
                $output = trim((string) Artisan::output());

                $processed++;
                if ($exitCode === 0) {
                    preg_match('/Baixados:\s*(\d+)/i', $output, $downloadedMatch);
                    preg_match('/Pulados:\s*(\d+)/i', $output, $skippedMatch);
                    preg_match('/Falhas:\s*(\d+)/i', $output, $failedMatch);

                    $downloaded = (int) ($downloadedMatch[1] ?? 0);
                    $skippedCount = (int) ($skippedMatch[1] ?? 0);
                    $failedCount = (int) ($failedMatch[1] ?? 0);

                    if ($failedCount > 0) {
                        $err++;
                        $this->pushError("{$id}: {$output}");
                    } elseif ($downloaded > 0) {
                        $ok++;
                        $this->pushLog("{$id} baixado para cache local.");
                    } else {
                        $skip += max(1, $skippedCount);
                        $this->pushLog("{$id} já estava em cache.");
                    }
                } else {
                    $err++;
                    $this->pushError("{$id}: falha ao executar cache ({$exitCode}).");
                }

                $this->updateProgress($this->jobId, [
                    'processed' => $processed,
                    'ok' => $ok,
                    'err' => $err,
                    'skip' => $skip,
                    'current' => $id,
                ]);
            }

            $this->finishProgress($this->jobId, [
                'processed' => $processed,
                'ok' => $ok,
                'err' => $err,
                'skip' => $skip,
                'current' => 'Cache de forwarders concluído.',
            ]);
        } catch (\Throwable $e) {
            Log::error('CacheForwarderImagesProgressJob failed', [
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
