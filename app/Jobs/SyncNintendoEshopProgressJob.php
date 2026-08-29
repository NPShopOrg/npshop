<?php

namespace App\Jobs;

use App\Jobs\Concerns\JobProgress;
use App\Services\NintendoEshopSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncNintendoEshopProgressJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, JobProgress;

    public int $timeout = 14400;
    public int $tries = 1;

    public function __construct(
        public string $jobId,
        public int $ownerId,
        public string $region = 'BR',
        public string $mode = 'pending',
        public int $limit = 120,
        public string $query = ''
    ) {
    }

    public function handle(NintendoEshopSyncService $service): void
    {
        $region = strtoupper(trim($this->region)) ?: 'BR';
        $mode = strtolower(trim($this->mode)) ?: 'pending';
        $limit = max(1, $this->limit);
        $query = trim($this->query);

        $targets = match ($mode) {
            'linked' => $service->linkedTargets($region, $limit, $query),
            'full' => $this->fullTargets($service, $region, $query),
            default => $service->unlinkedTargets($region, $limit, $query),
        };

        $total = $targets->count();
        $processed = 0;
        $ok = 0;
        $err = 0;

        $this->initProgress($this->jobId, $total, 'running', $this->ownerId);
        $this->updateProgress($this->jobId, [
            'operation' => 'sync_nintendo_eshop',
            'operation_label' => 'Sincronizando eShop oficial',
            'current' => $total > 0 ? 'Preparando lote da eShop...' : 'Nenhum alvo encontrado.',
            'logs' => [],
            'errors' => [],
            'summary' => [
                'region' => $region,
                'mode' => $mode,
            ],
        ]);

        if ($total === 0) {
            $this->finishProgress($this->jobId, [
                'current' => 'Nenhum título elegível encontrado para sincronização.',
            ]);

            return;
        }

        try {
            foreach ($targets as $target) {
                if ($this->isJobCanceled($this->jobId)) {
                    return;
                }

                $label = trim((string) ($target['slug'] ?? $target['url'] ?? ''));

                try {
                    $product = $service->fetchProductFromUrl((string) $target['url'], $region);
                    if (!$product) {
                        $processed++;
                        $err++;
                        $this->pushError(sprintf('%s: payload oficial não encontrado.', $label));
                        $this->updateProgressState($processed, $ok, $err, $label);
                        continue;
                    }

                    $upserted = $service->upsertProduct($product, $region);
                    $linkedGames = $service->linkGamesForProduct($product, $target);

                    $processed++;

                    if ($upserted) {
                        $ok++;
                        $this->pushLog(sprintf(
                            '%s: %s %s%s',
                            trim((string) ($product['title'] ?? $label)),
                            strtoupper(trim((string) ($product['currency'] ?? ''))),
                            (string) ($product['price_discount'] ?? $product['price_base'] ?? 'sem preço'),
                            $linkedGames > 0 ? " · {$linkedGames} vínculo(s)" : ''
                        ));
                    } else {
                        $err++;
                        $this->pushError(sprintf('%s: produto sem NSUID/título válido para persistência.', $label));
                    }

                    $this->updateProgressState($processed, $ok, $err, trim((string) ($product['title'] ?? $label)));
                } catch (\Throwable $e) {
                    $processed++;
                    $err++;
                    $this->pushError(sprintf('%s: %s', $label, $e->getMessage()));
                    $this->updateProgressState($processed, $ok, $err, $label);
                }
            }

            $this->finishProgress($this->jobId, [
                'processed' => $processed,
                'ok' => $ok,
                'err' => $err,
                'current' => 'Sincronização da eShop concluída.',
            ]);
        } catch (\Throwable $e) {
            Log::error('SyncNintendoEshopProgressJob failed', [
                'job_id' => $this->jobId,
                'message' => $e->getMessage(),
                'region' => $region,
                'mode' => $mode,
            ]);

            $this->failProgress($this->jobId, $e);
        }
    }

    protected function fullTargets(NintendoEshopSyncService $service, string $region, string $query): Collection
    {
        $linked = $service->linkedTargets($region, 5000, $query);
        $pending = $service->unlinkedTargets($region, 5000, $query);

        return $linked
            ->concat($pending)
            ->unique(fn (array $target) => strtolower(trim((string) ($target['nsuid'] ?? $target['slug'] ?? $target['url'] ?? ''))))
            ->values();
    }

    protected function updateProgressState(int $processed, int $ok, int $err, string $current): void
    {
        $this->updateProgress($this->jobId, [
            'processed' => $processed,
            'ok' => $ok,
            'err' => $err,
            'current' => $current,
        ]);
    }

    protected function pushLog(string $message): void
    {
        $state = Cache::get($this->getJobKey($this->jobId), []);
        $logs = array_slice(array_merge($state['logs'] ?? [], [$message]), -12);
        $this->updateProgress($this->jobId, ['logs' => $logs]);
    }

    protected function pushError(string $message): void
    {
        $state = Cache::get($this->getJobKey($this->jobId), []);
        $errors = array_slice(array_merge($state['errors'] ?? [], [$message]), -12);
        $logs = array_slice(array_merge($state['logs'] ?? [], ["ERRO: {$message}"]), -12);
        $this->updateProgress($this->jobId, [
            'errors' => $errors,
            'logs' => $logs,
        ]);
    }
}
