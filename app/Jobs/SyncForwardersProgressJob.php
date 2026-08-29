<?php

namespace App\Jobs;

use App\Jobs\Concerns\JobProgress;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SyncForwardersProgressJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, JobProgress;

    public int $timeout = 7200;
    public int $tries = 1;

    public function __construct(
        public string $jobId,
        public int $ownerId
    ) {
    }

    public function handle(): void
    {
        $disk = Storage::disk('public');
        $jsonPath = 'games/retrorom-titles.json';

        if (!$disk->exists($jsonPath)) {
            $this->failProgress($this->jobId, new \RuntimeException("JSON não encontrado em storage/app/public/{$jsonPath}"));
            return;
        }

        $json = json_decode((string) $disk->get($jsonPath), true);
        if (!is_array($json)) {
            $this->failProgress($this->jobId, new \RuntimeException('Erro ao decodificar JSON de forwarders.'));
            return;
        }

        $rows = collect($json)
            ->map(fn ($data, $id) => ['id' => (string) $id, 'data' => is_array($data) ? $data : []])
            ->filter(fn ($row) => trim((string) ($row['data']['name'] ?? '')) !== '')
            ->values();

        $total = $rows->count();
        $this->initProgress($this->jobId, $total, 'running', $this->ownerId);
        $this->updateState([
            'operation' => 'sync_forwarders',
            'operation_label' => 'Sincronizando forwarders',
            'current' => 'Preparando importação do JSON...',
            'skip' => 0,
        ]);

        $processed = 0;
        $ok = 0;
        $err = 0;

        try {
            foreach ($rows as $row) {
                if ($this->isJobCanceled($this->jobId)) {
                    return;
                }

                $id = strtoupper(trim((string) $row['id']));
                $data = $row['data'];
                $name = trim((string) ($data['name'] ?? ''));

                try {
                    preg_match('/\[(.*?)\]/', $name, $match);
                    $console = $this->normalizeConsole((string) ($match[1] ?? ''));
                    $sizeBytes = isset($data['size']) ? (int) $data['size'] : null;

                    DB::table('forwarders')->updateOrInsert(
                        ['id' => $id],
                        [
                            'name' => $name,
                            'console' => $console,
                            'icon_url' => $data['iconUrl'] ?? null,
                            'region' => $data['region'] ?? null,
                            'description' => $data['description'] ?? null,
                            'size_bytes' => $sizeBytes,
                        ]
                    );

                    $ok++;
                    $this->pushLog("{$id} sincronizado.");
                } catch (\Throwable $e) {
                    $err++;
                    $this->pushError("{$id}: {$e->getMessage()}");
                }

                $processed++;
                $this->updateState([
                    'processed' => $processed,
                    'ok' => $ok,
                    'err' => $err,
                    'current' => $name !== '' ? $name : $id,
                ]);
            }

            if ($this->isJobCanceled($this->jobId)) {
                return;
            }

            $this->updateState(['current' => 'Atualizando consoles nos jogos...']);
            $updatedGames = DB::update("
                UPDATE games g
                JOIN forwarders f ON f.id = g.titleid
                SET g.console = f.console
                WHERE g.console IS NULL OR g.console <> f.console
            ");

            $summary = [
                'games_total' => DB::table('games')->count(),
                'games_with_forwarder' => DB::table('games as g')
                    ->join('forwarders as f', 'f.id', '=', 'g.titleid')
                    ->count(),
                'games_updated' => (int) $updatedGames,
            ];

            $this->pushLog("Consoles atualizados em {$updatedGames} jogos.");
            $this->finishProgress($this->jobId, [
                'processed' => $processed,
                'ok' => $ok,
                'err' => $err,
                'current' => 'Sincronização concluída.',
                'summary' => $summary,
            ]);
        } catch (\Throwable $e) {
            Log::error('SyncForwardersProgressJob failed', [
                'job_id' => $this->jobId,
                'message' => $e->getMessage(),
            ]);
            $this->failProgress($this->jobId, $e);
        }
    }

    private function updateState(array $data): bool
    {
        return $this->updateProgress($this->jobId, $data);
    }

    private function pushLog(string $message): void
    {
        $state = Cache::get($this->getJobKey($this->jobId), []);
        $logs = array_slice(array_merge($state['logs'] ?? [], [$message]), -12);
        $this->updateState(['logs' => $logs]);
    }

    private function pushError(string $message): void
    {
        $state = Cache::get($this->getJobKey($this->jobId), []);
        $errors = array_slice(array_merge($state['errors'] ?? [], [$message]), -12);
        $this->updateState([
            'errors' => $errors,
            'logs' => array_slice(array_merge($state['logs'] ?? [], ["ERRO: {$message}"]), -12),
        ]);
    }

    private function normalizeConsole(string $value): string
    {
        $raw = strtolower(trim($value));
        if ($raw === '') {
            return 'other';
        }

        $map = [
            'ps1' => 'psx',
            'playstation' => 'psx',
            'playstation 1' => 'psx',
            'psx' => 'psx',
            'playstation portable' => 'psp',
            'psp' => 'psp',
            'playstation mini' => 'pspm',
            'ps mini' => 'pspm',
            'pspm' => 'pspm',
            'sega game gear' => 'gg',
            'game gear' => 'gg',
            'gg' => 'gg',
            'sega cd' => 'scd',
            'scd' => 'scd',
            'sega dreamcast' => 'sdc',
            'dreamcast' => 'sdc',
            'sdc' => 'sdc',
            'sega 32x' => '32x',
            '32x' => '32x',
            'atari 2600' => 'a26',
            'a26' => 'a26',
            'atari 7800' => 'a78',
            'a78' => 'a78',
            'atari jaguar' => 'jag',
            'jag' => 'jag',
            'commodore 64' => 'c64',
            'c64' => 'c64',
            'neo geo' => 'ngeo',
            'ngeo' => 'ngeo',
            'turbografx-16' => 'tg16',
            'turbografx16' => 'tg16',
            'tg16' => 'tg16',
            'master system' => 'sms',
            'sms' => 'sms',
            'sg-1000' => 'sg',
            'sg1000' => 'sg',
            'sg' => 'sg',
            'nintendo 64' => 'n64',
            'n64' => 'n64',
            'nintendo ds' => 'nds',
            'nds' => 'nds',
            'nintendo 3ds' => '3ds',
            '3ds' => '3ds',
            'game boy' => 'gb',
            'gb' => 'gb',
            'game boy color' => 'gbc',
            'gbc' => 'gbc',
            'game boy advance' => 'gba',
            'gba' => 'gba',
            'nes' => 'nes',
            'snes' => 'snes',
            'saturn' => 'saturn',
            'megadrive' => 'megadrive',
            'mega drive' => 'megadrive',
            'other' => 'other',
            'unknown' => 'other',
        ];

        return $map[$raw] ?? $raw;
    }
}
