<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SyncMissingGameTitlesFromNlib extends Command
{
    protected $signature = 'games:sync-missing-titles-nlib {--chunk=200} {--lang=pt}';
    protected $description = 'Resolve missing game titles from Nlib API using game titleid';

    public function handle()
    {
        $neededTitleIds = DB::table('games as g')
            ->leftJoin('external_game_titles as e', 'e.titleid', '=', 'g.titleid')
            ->whereNotNull('g.titleid')
            ->where('g.titleid', '<>', '')
            ->where(function ($q) {
                $q->whereNull('g.title')
                    ->orWhere('g.title', '');
            })
            ->whereNull('e.titleid')
            ->distinct()
            ->orderBy('g.titleid')
            ->pluck('g.titleid');

        $total = $neededTitleIds->count();

        if ($total === 0) {
            $this->info('Nenhum game sem título para resolver.');
            return 0;
        }

        $this->info("TitleIDs necessários: {$total}");

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $rows = [];
        $now = now();

        foreach ($neededTitleIds as $titleId) {
            $titleId = strtoupper(trim((string) $titleId));

            if (!preg_match('/^[0-9A-F]{16}$/', $titleId)) {
                $bar->advance();
                continue;
            }

            try {
                $response = Http::timeout(20)
                    ->retry(2, 300, throw: false)
                    ->acceptJson()
                    ->get("https://api.nlib.cc/nx/{$titleId}", [
                        'lang' => 'pt',
                        'fields' => 'name,publisher,releaseDate,type,isDemo',
                    ]);

                if ($response->status() === 404) {
                    $rows[] = [
                        'titleid' => strtolower($titleId),
                        'title' => null,
                        'publisher' => null,
                        'release_date' => null,
                        'type' => null,
                        'is_demo' => 0,
                        'source' => 'nlib',
                        'raw_json' => json_encode(['not_found' => true], JSON_UNESCAPED_UNICODE),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                } elseif ($response->successful()) {
                    $data = $response->json();

                    $rows[] = [
                        'titleid' => strtolower($data['id'] ?? $titleId),
                        'title' => !empty($data['name']) ? trim((string) $data['name']) : null,
                        'publisher' => !empty($data['publisher']) ? trim((string) $data['publisher']) : null,
                        'release_date' => !empty($data['releaseDate']) ? $data['releaseDate'] : null,
                        'type' => !empty($data['type']) ? trim((string) $data['type']) : null,
                        'is_demo' => !empty($data['isDemo']) ? 1 : 0,
                        'source' => 'nlib',
                        'raw_json' => json_encode($data, JSON_UNESCAPED_UNICODE),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                } else {
                    $this->newLine();
                    $this->warn("Erro HTTP {$response->status()} para {$titleId}");
                }
            } catch (\Throwable $e) {
                $this->newLine();
                $this->warn("Erro para {$titleId}: {$e->getMessage()}");
            }

            if (count($rows) >= 500) {
                DB::table('external_game_titles')->upsert(
                    $rows,
                    ['titleid'],
                    ['title', 'publisher', 'release_date', 'type', 'is_demo', 'source', 'raw_json', 'updated_at']
                );

                $rows = [];
            }

            $bar->advance();
        }

        if (!empty($rows)) {
            DB::table('external_game_titles')->upsert(
                $rows,
                ['titleid'],
                ['title', 'publisher', 'release_date', 'type', 'is_demo', 'source', 'raw_json', 'updated_at']
            );
        }

        $bar->finish();
        $this->newLine(2);

        $updated = DB::update("
        UPDATE games g
        LEFT JOIN external_game_titles e ON e.titleid = g.titleid
        SET g.title = e.title
        WHERE (g.title IS NULL OR g.title = '')
          AND e.title IS NOT NULL
          AND e.title <> ''
    ");

        $this->info("Games atualizados com título: {$updated}");

        return 0;
    }
}