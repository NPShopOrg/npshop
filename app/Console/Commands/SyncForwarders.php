<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SyncForwarders extends Command
{
    protected $signature = 'forwarders:sync';
    protected $description = 'Sincroniza forwarders do JSON com o banco';

    public function handle()
    {
        $jsonPath = 'games/retrorom-titles.json';

        if (!Storage::disk('public')->exists($jsonPath)) {
            $this->error("JSON não encontrado em storage/app/public/{$jsonPath}");
            return;
        }

        $json = json_decode(Storage::disk('public')->get($jsonPath), true);

        if (!$json) {
            $this->error("Erro ao decodificar JSON.");
            return;
        }

        $count = 0;

        DB::beginTransaction();

        try {

            foreach ($json as $id => $f) {
                $name = (string) ($f['name'] ?? '');
                if ($name === '') {
                    continue;
                }

                // Extrai console do nome: "Neko Tomo [3ds]"
                preg_match('/\[(.*?)\]/', $name, $m);
                $console = $this->normalizeConsole((string)($m[1] ?? ''));
                $sizeBytes = isset($f['size']) ? (int) $f['size'] : null;

                DB::table('forwarders')->updateOrInsert(
                    ['id' => $id],
                    [
                        'name' => $name,
                        'console' => $console,
                        'icon_url' => $f['iconUrl'] ?? null,
                        'region' => $f['region'] ?? null,
                        'description' => $f['description'] ?? null,
                        'size_bytes' => $sizeBytes,
                    ]
                );

                $count++;
            }

            // =========================
            // DIAGNÓSTICO GAMES x FORWARDERS
            // =========================

            $totalGames = DB::table('games')->count();

            $gamesComForwarder = DB::table('games as g')
                ->join('forwarders as f', 'f.id', '=', 'g.titleid')
                ->count();

            $gamesSemForwarder = $totalGames - $gamesComForwarder;

            $consolesDiferentes = DB::table('games as g')
                ->join('forwarders as f', 'f.id', '=', 'g.titleid')
                ->where(function ($q) {
                    $q->whereNull('g.console')
                        ->orWhereColumn('g.console', '!=', 'f.console');
                })
                ->count();

            $titleIdInvalidos = DB::table('games as g')
                ->leftJoin('forwarders as f', 'f.id', '=', 'g.titleid')
                ->whereNull('f.id')
                ->whereNotNull('g.titleid')
                ->count();

            // =========================
            // ATUALIZA console EM games
            // =========================

            $updated = DB::update("
                UPDATE games g
                JOIN forwarders f ON f.id = g.titleid
                SET g.console = f.console
                WHERE g.console IS NULL OR g.console <> f.console
            ");

            DB::commit();

            // =========================
            // OUTPUT
            // =========================

            $this->info("Sync concluído. {$count} forwarders processados.");
            $this->line("------ DIAGNÓSTICO ------");
            $this->line("Games totais: {$totalGames}");
            $this->line("Games com forwarder: {$gamesComForwarder}");
            $this->line("Games sem forwarder: {$gamesSemForwarder}");
            $this->line("TitleIDs inválidos: {$titleIdInvalidos}");
            $this->line("Consoles diferentes antes do update: {$consolesDiferentes}");
            $this->line("Games atualizados agora: {$updated}");


        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error("Erro: " . $e->getMessage());
        }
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
