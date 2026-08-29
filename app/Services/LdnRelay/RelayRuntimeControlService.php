<?php

namespace App\Services\LdnRelay;

use App\Models\LdnRelayRuntimeStat;
use Symfony\Component\Process\Process;

class RelayRuntimeControlService
{
    /**
     * @return array{ok: bool, message: string, output: string}
     */
    public function start(string $runtimeName = 'udp-main'): array
    {
        $runtime = $this->resolveRuntime($runtimeName);
        if ($runtime && $this->isRuntimeOnline($runtime)) {
            return [
                'ok' => true,
                'message' => 'Servidor LDN já está em execução.',
                'output' => '',
            ];
        }

        $startCommand = trim((string) config('ldn-relay.control.start_command', ''));
        if ($startCommand !== '') {
            return $this->runCommand($startCommand, 'Servidor LDN iniciado via comando custom.');
        }

        $fallback = $this->startViaArtisanFallback();
        if ($fallback['ok']) {
            return $fallback;
        }

        return [
            'ok' => false,
            'message' => 'Falha ao iniciar servidor LDN.',
            'output' => $fallback['output'],
        ];
    }

    /**
     * @return array{ok: bool, message: string, output: string}
     */
    public function stop(string $runtimeName = 'udp-main'): array
    {
        $stopCommand = trim((string) config('ldn-relay.control.stop_command', ''));
        if ($stopCommand !== '') {
            return $this->runCommand($stopCommand, 'Servidor LDN parado via comando custom.');
        }

        $runtime = $this->resolveRuntime($runtimeName);
        if (!$runtime || empty($runtime->pid)) {
            return [
                'ok' => true,
                'message' => 'Servidor LDN já estava parado.',
                'output' => '',
            ];
        }

        $pid = (int) $runtime->pid;
        if ($pid <= 0) {
            return [
                'ok' => true,
                'message' => 'Servidor LDN já estava parado.',
                'output' => '',
            ];
        }

        $killed = false;
        if (function_exists('posix_kill')) {
            $killed = @posix_kill($pid, SIGTERM);
        }

        if (!$killed) {
            $kill = new Process(['kill', '-TERM', (string) $pid], base_path());
            $kill->setTimeout(5);
            $kill->run();
            $killed = $kill->isSuccessful();
        }

        if ($killed) {
            $runtime->forceFill([
                'status' => 'stopped',
                'pid' => null,
                'stopped_at' => now(),
                'last_heartbeat_at' => now(),
            ])->save();

            return [
                'ok' => true,
                'message' => "Servidor LDN parado (PID {$pid}).",
                'output' => '',
            ];
        }

        return [
            'ok' => false,
            'message' => "Não foi possível parar o servidor LDN (PID {$pid}).",
            'output' => '',
        ];
    }

    /**
     * @return array{ok: bool, message: string, output: string}
     */
    public function restart(string $runtimeName = 'udp-main'): array
    {
        $restartCommand = trim((string) config('ldn-relay.control.restart_command', ''));
        if ($restartCommand !== '') {
            return $this->runCommand($restartCommand, 'Servidor LDN reiniciado via comando custom.');
        }

        $stop = $this->stop($runtimeName);
        if (!$stop['ok']) {
            return $stop;
        }

        usleep(350000);

        $start = $this->start($runtimeName);
        if (!$start['ok']) {
            return $start;
        }

        return [
            'ok' => true,
            'message' => 'Servidor LDN reiniciado.',
            'output' => trim($stop['output'] . "\n" . $start['output']),
        ];
    }

    public function detectControlMode(): string
    {
        if (trim((string) config('ldn-relay.control.start_command', '')) !== '') {
            return 'Comando custom';
        }

        return 'Fallback artisan';
    }

    private function resolveRuntime(string $runtimeName): ?LdnRelayRuntimeStat
    {
        return LdnRelayRuntimeStat::query()->where('name', $runtimeName)->first();
    }

    private function isRuntimeOnline(LdnRelayRuntimeStat $runtime): bool
    {
        $window = max(4, (int) config('ldn-relay.runtime_heartbeat_seconds', 2) * 3);
        if ($runtime->status !== 'running' || !$runtime->last_heartbeat_at) {
            return false;
        }

        return $runtime->last_heartbeat_at->greaterThanOrEqualTo(now()->subSeconds($window));
    }

    /**
     * @return array{ok: bool, message: string, output: string}
     */
    private function runCommand(string $command, string $successMessage): array
    {
        $process = Process::fromShellCommandline($command, base_path());
        $process->setTimeout(20);
        $process->run();

        $output = trim($process->getOutput() . "\n" . $process->getErrorOutput());
        if ($process->isSuccessful()) {
            return [
                'ok' => true,
                'message' => $successMessage,
                'output' => $output,
            ];
        }

        return [
            'ok' => false,
            'message' => 'Comando de controle retornou erro.',
            'output' => $output,
        ];
    }

    /**
     * @return array{ok: bool, message: string, output: string}
     */
    private function startViaArtisanFallback(): array
    {
        $logPath = trim((string) config('ldn-relay.control.log_file', storage_path('logs/ldn-relay-worker.log')));
        $cmd = trim((string) config('ldn-relay.control.fallback_start_command', 'php artisan ldn-relay:serve --name=udp-main'));
        if ($cmd === '') {
            return [
                'ok' => false,
                'message' => 'Comando fallback não configurado.',
                'output' => '',
            ];
        }

        $shell = 'nohup ' . $cmd . ' >> ' . escapeshellarg($logPath) . ' 2>&1 &';
        $process = Process::fromShellCommandline($shell, base_path());
        $process->setTimeout(8);
        $process->run();

        if ($process->isSuccessful()) {
            return [
                'ok' => true,
                'message' => 'Servidor LDN iniciado (fallback artisan).',
                'output' => trim($process->getOutput() . "\n" . $process->getErrorOutput()),
            ];
        }

        return [
            'ok' => false,
            'message' => 'Falha ao iniciar via fallback artisan.',
            'output' => trim($process->getOutput() . "\n" . $process->getErrorOutput()),
        ];
    }
}

