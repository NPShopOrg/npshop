<?php

namespace App\Jobs;

use App\Jobs\Concerns\JobProgress;
use App\Services\SwitchIgdbEnricher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EnrichSwitchIgdbBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, JobProgress;

    public int $timeout = 14400;
    public int $tries = 1;

    public function __construct(
        public string $jobId,
        public int $ownerId,
        public int $limit = 300,
        public bool $onlyMissing = true
    ) {
    }

    public function handle(SwitchIgdbEnricher $enricher): void
    {
        $query = DB::table('games')
            ->selectRaw('DISTINCT UPPER(TRIM(games.titleid)) as titleid')
            ->leftJoin('retro_game_metadata as rm', 'rm.titleid', '=', 'games.titleid')
            ->where('games.status', 'active')
            ->where(function ($builder) {
                $builder->whereRaw('LOWER(COALESCE(games.console, "")) like ?', ['%switch%'])
                    ->orWhereNotNull('games.eshop_nsuid');
            })
            ->whereRaw("UPPER(TRIM(games.titleid)) REGEXP '^[0-9A-F]{16}$'")
            ->orderBy('titleid');

        if ($this->onlyMissing) {
            $query->where(function ($builder) {
                $builder->whereNull('rm.titleid')
                    ->orWhereNull('rm.source')
                    ->orWhere('rm.source', '!=', 'igdb');
            });
        }

        $ids = $query->limit(max(1, $this->limit))->pluck('titleid')->values();
        $total = $ids->count();

        $this->initProgress($this->jobId, $total, 'running', $this->ownerId);
        $this->updateProgress($this->jobId, [
            'operation' => 'enrich_switch_igdb',
            'operation_label' => 'Enriquecendo jogos Switch via IGDB',
            'current' => $total > 0 ? 'Preparando lote...' : 'Nenhum jogo pendente.',
        ]);

        if ($total === 0) {
            $this->finishProgress($this->jobId, ['current' => 'Nenhum jogo Switch pendente de IGDB.']);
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

                $result = $enricher->enrichByTitleId((string) $id);
                $processed++;

                if ($result['ok'] ?? false) {
                    $ok++;
                    $this->pushLog("{$id} enriquecido via IGDB.");
                } else {
                    $err++;
                    $this->pushError("{$id}: " . ($result['reason'] ?? 'falha desconhecida'));
                }

                $this->updateProgress($this->jobId, [
                    'processed' => $processed,
                    'ok' => $ok,
                    'err' => $err,
                    'current' => (string) $id,
                ]);
            }

            $this->finishProgress($this->jobId, [
                'processed' => $processed,
                'ok' => $ok,
                'err' => $err,
                'current' => 'Enriquecimento Switch concluído.',
            ]);
        } catch (\Throwable $e) {
            Log::error('EnrichSwitchIgdbBatchJob failed', [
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
