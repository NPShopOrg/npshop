<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use App\Jobs\ScanB2StorageJob;

class ScanB2StorageCommand extends Command
{
    protected $signature = 'b2:scan 
        {action=dispatch : dispatch|run|status|cancel}
        {--job-id= : ID do job}
        {--user-id=15906}
        {--requested-by=}
        {--mode=complete : complete|only_new}
        {--strict-metadata=1 : 1 para validar com header/CNMT, 0 para heurística rápida}
        {--force-rescan=0 : 1 para ignorar cache de arquivos completos}';

    protected $description = 'Gerencia o Scan do B2 Storage';

    public function handle()
    {
        $action = $this->argument('action');
        $jobId = $this->option('job-id') ?: (string) Str::uuid();

        switch ($action) {
            case 'dispatch':
                $this->dispatchJob($jobId);
                break;

            case 'run':
                $this->runInline($jobId);
                break;

            case 'status':
                $this->showStatus($jobId);
                break;

            case 'cancel':
                $this->cancelJob($jobId);
                break;

            default:
                $this->error("Ação inválida. Use: dispatch | run | status | cancel");
        }
    }

    private function dispatchJob(string $jobId): void
    {
        ScanB2StorageJob::dispatch(
            jobId: $jobId,
            userId: (int) $this->option('user-id'),
            requestedByUserId: $this->option('requested-by'),
            mode: (string) $this->option('mode'),
            strictMetadata: (bool) ((int) $this->option('strict-metadata') === 1),
            forceRescan: (bool) ((int) $this->option('force-rescan') === 1)
        )->onQueue('high');

        $this->info("🚀 Job despachado!");
        $this->line("Job ID: {$jobId}");
    }

    private function showStatus(string $jobId): void
    {
        $data = Cache::get($this->jobKey($jobId));
        
        if (!is_array($data) || $data === []) {
            $this->warn("Job não encontrado.");
            return;
        }

        $this->info("📊 Status do Job {$jobId}");
        $this->line("Status: " . ($data['status'] ?? 'unknown'));
        $this->line("Processados: " . ($data['processed'] ?? 0));
        $this->line("OK: " . ($data['ok'] ?? 0));
        $this->line("Skip: " . ($data['skip'] ?? 0));
        $this->line("Erro: " . ($data['err'] ?? 0));
        $this->line("Atual: " . ($data['current'] ?? '-'));
    }

    private function runInline(string $jobId): void
    {
        $this->info("▶ Executando importação inline (sem fila)...");
        $job = new ScanB2StorageJob(
            jobId: $jobId,
            userId: (int) $this->option('user-id'),
            requestedByUserId: $this->option('requested-by') !== null ? (int) $this->option('requested-by') : null,
            mode: (string) $this->option('mode'),
            strictMetadata: (bool) ((int) $this->option('strict-metadata') === 1),
            forceRescan: (bool) ((int) $this->option('force-rescan') === 1)
        );

        $job->handle();

        $this->info("✅ Execução inline concluída.");
        $this->line("Job ID: {$jobId}");
    }

    private function cancelJob(string $jobId): void
    {
        $key = $this->jobKey($jobId);
        $state = Cache::get($key, []);
        if (!is_array($state)) {
            $state = [];
        }
        $state['status'] = 'canceled';
        $state['finished_at'] = now()->toIso8601String();
        Cache::put($key, $state, now()->addHours(6));

        $this->warn("🛑 Job marcado para cancelamento.");
    }

    private function jobKey(string $jobId): string
    {
        return "npshop:job:{$jobId}";
    }
}
