<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NormalizeForwarderConsoles extends Command
{
    protected $signature = 'forwarders:normalize-consoles {--dry-run : Apenas exibe o que seria alterado}';

    protected $description = 'Normaliza forwarders.console para codigos canonicos usados no app/site.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $rows = DB::table('forwarders')->select(['id', 'console'])->get();
        $changes = [];

        foreach ($rows as $row) {
            $current = (string) ($row->console ?? '');
            $normalized = $this->normalizeConsole($current);
            if ($normalized !== $current) {
                $changes[$current . ' -> ' . $normalized] = ($changes[$current . ' -> ' . $normalized] ?? 0) + 1;
                if (!$dryRun) {
                    DB::table('forwarders')->where('id', $row->id)->update([
                        'console' => $normalized,
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        if (empty($changes)) {
            $this->info('Nada para normalizar.');
            return self::SUCCESS;
        }

        arsort($changes);
        foreach ($changes as $pair => $count) {
            $this->line("{$count}x {$pair}");
        }

        $this->info(($dryRun ? 'Simulado' : 'Aplicado') . ': ' . array_sum($changes) . ' registros alterados.');
        return self::SUCCESS;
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

