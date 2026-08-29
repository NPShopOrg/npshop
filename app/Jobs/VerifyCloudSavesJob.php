<?php

namespace App\Jobs;

use App\Services\SaveCloudVerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class VerifyCloudSavesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Concerns\JobProgress;

    public int $tries = 3;
    public int $timeout = 180;

    public function __construct(
        public string $jobId,
        public int $userId,
        public int $page = 1,
        public int $perPage = 120,
        public bool $onlyMissingCloud = false
    )
    {
    }

    public function handle(SaveCloudVerificationService $service): void
    {
        try {
            if ($this->page === 1) {
                $this->initProgress($this->jobId, 1, 'running');
                $this->updateProgress($this->jobId, [
                    'current' => 'Iniciando verificação de saves na nuvem...',
                ]);
            } elseif ($this->isJobCanceled($this->jobId)) {
                return;
            }

            $summary = $service->verifyForUserPage(
                userId: $this->userId,
                page: $this->page,
                perPage: $this->perPage,
                onlyMissingCloud: $this->onlyMissingCloud
            );

            $totalPages = max(1, (int)($summary['total_pages'] ?? 1));
            $state = Cache::get("npshop:job:{$this->jobId}", []);
            $aggChecked = (int)($state['checked'] ?? 0) + (int)($summary['checked'] ?? 0);
            $aggRelinked = (int)($state['relinked'] ?? 0) + (int)($summary['relinked'] ?? 0);
            $aggMissing = (int)($state['missing'] ?? 0) + (int)($summary['missing'] ?? 0);
            $aggErrors = (int)($state['verify_errors'] ?? 0) + (int)($summary['errors'] ?? 0);
            $aggDiscovered = (int)($state['discovered'] ?? 0) + (int)($summary['discovered'] ?? 0);

            $this->updateProgress($this->jobId, [
                'status' => 'running',
                'total' => $totalPages,
                'processed' => min($this->page, $totalPages),
                'ok' => $aggRelinked + $aggDiscovered,
                'err' => $aggErrors,
                'checked' => $aggChecked,
                'relinked' => $aggRelinked,
                'missing' => $aggMissing,
                'discovered' => $aggDiscovered,
                'verify_errors' => $aggErrors,
                'current' => "Página {$this->page}/{$totalPages} processada.",
            ]);

            Log::info('VerifyCloudSavesJob page completed', [
                'job_id' => $this->jobId,
                'user_id' => $this->userId,
                'page' => $this->page,
                'per_page' => $this->perPage,
                'summary' => $summary,
            ]);

            if ($this->isJobCanceled($this->jobId)) {
                return;
            }

            if (!empty($summary['has_more'])) {
                self::dispatch(
                    jobId: $this->jobId,
                    userId: $this->userId,
                    page: $this->page + 1,
                    perPage: $this->perPage,
                    onlyMissingCloud: $this->onlyMissingCloud
                )->onQueue('default');
                return;
            }

            $finalState = Cache::get("npshop:job:{$this->jobId}", []);
            $this->finishProgress($this->jobId, [
                'processed' => $totalPages,
                'total' => $totalPages,
                'ok' => (int)($finalState['ok'] ?? 0),
                'err' => (int)($finalState['err'] ?? 0),
                'current' => 'Verificação concluída.',
            ]);
        } catch (\Throwable $e) {
            $this->failProgress($this->jobId, $e);
            throw $e;
        }
    }
}
