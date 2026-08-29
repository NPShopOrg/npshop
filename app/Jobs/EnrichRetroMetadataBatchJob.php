<?php

namespace App\Jobs;

use App\Jobs\Concerns\JobProgress;
use App\Services\Retro\RetroMetadataEnricher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EnrichRetroMetadataBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, JobProgress;

    public int $timeout = 7200;
    public int $tries = 1;

    public function __construct(
        public string $jobId,
        public int $ownerId,
        public int $limit = 500,
        public bool $fromLibrary = true,
        public bool $onlyMissing = true
    ) {
    }

    public function handle(RetroMetadataEnricher $enricher): void
    {
        $query = $this->fromLibrary
            ? DB::table('forwarders as f')
                ->selectRaw('DISTINCT f.id as id')
                ->orderBy('f.id')
            : DB::table('forwarders')
                ->select('id')
                ->whereRaw("UPPER(id) LIKE '05%'")
                ->orderBy('id');

        if ($this->onlyMissing) {
            if ($this->fromLibrary) {
                $query->leftJoin('retro_game_metadata as rm', 'rm.titleid', '=', 'f.id');
                $query->where(function ($where) {
                    $where->whereNull('rm.titleid')
                        ->orWhereNull('f.icon_url')
                        ->orWhereRaw("TRIM(COALESCE(f.icon_url, '')) = ''")
                        ->orWhereRaw("LOWER(COALESCE(f.icon_url, '')) NOT LIKE ?", ['%/site/images/%_icon.%']);
                });
            } else {
                $query->leftJoin('retro_game_metadata as rm', 'rm.titleid', '=', 'forwarders.id');
                $query->where(function ($where) {
                    $where->whereNull('rm.titleid')
                        ->orWhereNull('forwarders.icon_url')
                        ->orWhereRaw("TRIM(COALESCE(forwarders.icon_url, '')) = ''")
                        ->orWhereRaw("LOWER(COALESCE(forwarders.icon_url, '')) NOT LIKE ?", ['%/site/images/%_icon.%']);
                });
            }
        }

        $rows = $query->limit(max(1, $this->limit))->get();
        $total = $rows->count();

        $this->initProgress($this->jobId, $total, 'running', $this->ownerId);
        $this->updateProgress($this->jobId, [
            'operation' => 'enrich_forwarders',
            'operation_label' => 'Enriquecendo metadados retro',
            'current' => $total > 0 ? 'Preparando lote...' : 'Nada para processar.',
            'skip' => 0,
        ]);

        if ($total === 0) {
            $this->finishProgress($this->jobId, [
                'current' => 'Nenhum forwarder pendente de enriquecimento.',
            ]);
            return;
        }

        $processed = 0;
        $ok = 0;
        $err = 0;

        try {
            foreach ($rows as $row) {
                if ($this->isJobCanceled($this->jobId)) {
                    return;
                }

                $id = strtoupper(trim((string) ($row->id ?? '')));
                $result = $enricher->enrichByTitleId($id);

                $processed++;
                if ($result['ok'] ?? false) {
                    $ok++;
                    $this->pushLog("{$id} enriquecido via " . ($result['source'] ?? 'local') . '.');
                } else {
                    $err++;
                    $this->pushError("{$id}: " . ($result['reason'] ?? 'falha desconhecida'));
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
                'current' => 'Enriquecimento concluído.',
            ]);
        } catch (\Throwable $e) {
            Log::error('EnrichRetroMetadataBatchJob failed', [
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
