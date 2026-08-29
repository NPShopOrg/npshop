<?php

namespace App\Console\Commands;

use App\Models\SysmoduleInstallJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Rede de segurança contra installs travados: um job que fica RUNNING com
 * percent=0 por muito tempo (o sysmodule pegou mas nunca começou a baixar 1
 * byte) é re-enfileirado; após N tentativas, marca FAILED com motivo claro —
 * assim o app mostra um erro real em vez de ficar em "queued" pra sempre.
 *
 * Downloads que progridem (percent>0) NUNCA são tocados — não afeta velocidade.
 */
class SysmoduleInstallWatchdogCommand extends Command
{
    protected $signature = 'nps:sysmodule-install-watchdog
        {--stuck-minutes=3 : Minutos em RUNNING+percent=0 p/ considerar travado}
        {--max-retries=3   : Re-enfileiramentos antes de falhar}';

    protected $description = 'Recupera installs travados (RUNNING sem progresso) e falha após N tentativas';

    public function handle(): int
    {
        $stuckMinutes = max(1, (int) $this->option('stuck-minutes'));
        $maxRetries   = max(1, (int) $this->option('max-retries'));
        $stuckBefore  = now()->subMinutes($stuckMinutes);

        // Travado = pegou (started_at) há >N min mas nunca baixou 1 byte (percent=0).
        $stuck = SysmoduleInstallJob::query()
            ->where('status', SysmoduleInstallJob::STATUS_RUNNING)
            ->where('percent', 0)
            ->whereNotNull('started_at')
            ->where('started_at', '<=', $stuckBefore)
            ->get();

        $requeued = 0;
        $failed = 0;

        foreach ($stuck as $job) {
            $retries = (int) ($job->retries ?? 0);

            if ($retries >= $maxRetries) {
                $job->update([
                    'status'  => SysmoduleInstallJob::STATUS_FAILED,
                    'stage'   => 'failed',
                    'message' => "Instalação não iniciou após {$maxRetries} tentativas — o download não começou no console.",
                ]);
                $failed++;
                Log::warning('sysmodule_install_watchdog_failed', [
                    'job' => $job->id, 'device' => $job->device_id, 'title' => $job->title_id, 'retries' => $retries,
                ]);
            } else {
                // Re-enfileira: volta a QUEUED (o poll normal serve de novo),
                // zera started_at e conta a tentativa.
                $job->update([
                    'status'     => SysmoduleInstallJob::STATUS_QUEUED,
                    'stage'      => 'queued',
                    'started_at' => null,
                    'retries'    => $retries + 1,
                ]);
                $requeued++;
                Log::info('sysmodule_install_watchdog_requeued', [
                    'job' => $job->id, 'device' => $job->device_id, 'retry' => $retries + 1,
                ]);
            }
        }

        $this->info("watchdog: verificados={$stuck->count()} re-enfileirados={$requeued} falhados={$failed}");
        return self::SUCCESS;
    }
}
