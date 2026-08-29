<?php

namespace App\Jobs;

use App\Jobs\Concerns\JobProgress;
use App\Services\TinfoilTitleAnalyzer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AnalyzeTinfoilTitlesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, JobProgress;

    public int $timeout = 14400;
    public int $tries = 1;

    /**
     * @param array<int, string> $titleIds
     */
    public function __construct(
        public string $jobId,
        public int $ownerId,
        public array $titleIds
    ) {
    }

    public function handle(TinfoilTitleAnalyzer $analyzer): void
    {
        $titleIds = array_values(array_unique(array_filter(array_map(
            static fn ($value) => nps_normalize_titleid((string) $value),
            $this->titleIds
        ))));

        $total = count($titleIds);
        $processed = 0;
        $ok = 0;
        $err = 0;

        $this->initProgress($this->jobId, $total, 'running', $this->ownerId);
        $this->updateProgress($this->jobId, [
            'operation' => 'analyze_tinfoil_titles',
            'operation_label' => 'Analisando patches/cheats via Tinfoil',
            'current' => $total > 0 ? 'Preparando lote...' : 'Nenhum TitleID selecionado.',
            'logs' => [],
            'errors' => [],
        ]);

        if ($total === 0) {
            $this->finishProgress($this->jobId, [
                'current' => 'Nenhum TitleID válido informado.',
            ]);

            return;
        }

        try {
            foreach ($titleIds as $titleId) {
                if ($this->isJobCanceled($this->jobId)) {
                    return;
                }

                $result = $analyzer->analyzeAndPersist($titleId);
                $processed++;

                if ($result['ok'] ?? false) {
                    $ok++;
                    $patchCount = (int) data_get($result, 'summary.patch_count', 0);
                    $cheatCount = (int) data_get($result, 'summary.cheat_count', 0);
                    $persisted = (array) ($result['persisted'] ?? []);
                    $this->pushLog(sprintf(
                        '%s: %d patches, %d cheats, %d builds persistidos.',
                        $titleId,
                        $patchCount,
                        $cheatCount,
                        (int) ($persisted['module_builds_upserted'] ?? 0)
                    ));
                } else {
                    $err++;
                    $this->pushError(sprintf(
                        '%s: %s',
                        $titleId,
                        (string) ($result['message'] ?? $result['reason'] ?? 'falha desconhecida')
                    ));
                }

                $this->updateProgress($this->jobId, [
                    'processed' => $processed,
                    'ok' => $ok,
                    'err' => $err,
                    'current' => $titleId,
                ]);
            }

            $this->finishProgress($this->jobId, [
                'processed' => $processed,
                'ok' => $ok,
                'err' => $err,
                'current' => 'Análise Tinfoil concluída.',
            ]);
        } catch (\Throwable $e) {
            Log::error('AnalyzeTinfoilTitlesJob failed', [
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
