<?php

namespace App\Console\Commands;

use App\Models\TitledbEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;

class SyncTitledbCommand extends Command
{
    protected $signature = 'titledb:sync';
    protected $description = 'Sync Switch titles and metadata from Blawar TitleDB';

    public function handle()
    {
        ini_set('memory_limit', '4G');

        $urls = [
            'versions' => 'https://raw.githubusercontent.com/blawar/titledb/master/versions.json',
            'cheats'   => 'https://raw.githubusercontent.com/blawar/titledb/master/cheats.json',
            'cnmts'    => 'https://raw.githubusercontent.com/blawar/titledb/master/cnmts.json',
            'ncas'     => 'https://raw.githubusercontent.com/blawar/titledb/master/ncas.json',
            'us'       => 'https://raw.githubusercontent.com/blawar/titledb/master/US.en.json',
            'pt'       => 'https://raw.githubusercontent.com/blawar/titledb/master/PT.pt.json',
        ];

        $data = [];

        foreach ($urls as $key => $url) {
            $this->info("Fetching {$key}...");

            try {
                $response = Http::timeout(180)->get($url);

                if (!$response->successful()) {
                    $this->error("Failed to fetch {$key}: HTTP {$response->status()}");

                    if ($key === 'us') {
                        return self::FAILURE;
                    }

                    $data[$key] = [];
                    continue;
                }

                $json = $response->json();

                if (!is_array($json)) {
                    $this->error("Invalid JSON structure for {$key}");

                    if ($key === 'us') {
                        return self::FAILURE;
                    }

                    $data[$key] = [];
                    continue;
                }

                $data[$key] = $json;
            } catch (\Throwable $e) {
                $this->error("Exception fetching {$key}: " . $e->getMessage());

                if ($key === 'us') {
                    return self::FAILURE;
                }

                $data[$key] = [];
            }
        }

        $this->newLine();
        $this->info('Raw counts:');
        $this->line('US raw entries: ' . count($data['us']));
        $this->line('PT raw entries: ' . count($data['pt']));
        $this->line('Versions raw entries: ' . count($data['versions']));
        $this->line('Cheats raw entries: ' . count($data['cheats']));
        $this->line('CNMTs raw entries: ' . count($data['cnmts']));
        $this->line('NCAs raw entries: ' . count($data['ncas']));

        $normalizeTitleId = function ($value): ?string {
            $value = strtolower(trim((string) $value));

            if (strlen($value) !== 16 || !ctype_xdigit($value)) {
                return null;
            }

            return $value;
        };

        $normalizeAssocByKey = function (array $source) use ($normalizeTitleId): array {
            $normalized = [];

            foreach ($source as $key => $value) {
                $tid = $normalizeTitleId($key);
                if ($tid === null) {
                    continue;
                }

                $normalized[$tid] = $value;
            }

            return $normalized;
        };

        $this->info('Normalizing base catalogs by titleid...');

        // US/PT are keyed by nsuId, but contain the real titleid in field "id"
        $bases = [];

        foreach ($data['us'] as $nsuId => $usData) {
            if (!is_array($usData)) {
                continue;
            }

            $tid = $normalizeTitleId($usData['id'] ?? null);
            if ($tid === null) {
                continue;
            }

            $bases[$tid] = $usData;
        }

        $this->info('Applying PT overrides...');
        foreach ($data['pt'] as $nsuId => $ptData) {
            if (!is_array($ptData)) {
                continue;
            }

            $tid = $normalizeTitleId($ptData['id'] ?? null);
            if ($tid === null) {
                continue;
            }

            if (!isset($bases[$tid])) {
                $bases[$tid] = $ptData;
                continue;
            }

            // Override localized fields when present
            if (!empty($ptData['name'])) {
                $bases[$tid]['name'] = $ptData['name'];
            }

            if (!empty($ptData['description'])) {
                $bases[$tid]['description'] = $ptData['description'];
            }

            // Fill optional metadata if US entry is missing them
            foreach ([
                         'bannerUrl',
                         'iconUrl',
                         'publisher',
                         'developer',
                         'category',
                         'releaseDate',
                         'rating',
                         'numberOfPlayers',
                         'screenshots',
                         'languages',
                         'nsuId',
                         'region',
                     ] as $field) {
                if (
                    (!isset($bases[$tid][$field]) || $bases[$tid][$field] === null || $bases[$tid][$field] === '')
                    && array_key_exists($field, $ptData)
                ) {
                    $bases[$tid][$field] = $ptData[$field];
                }
            }
        }

        unset($data['us'], $data['pt']);

        $this->info('Normalizing versions / cheats / cnmts by titleid...');
        $versions = $normalizeAssocByKey($data['versions']);
        $cheats   = $normalizeAssocByKey($data['cheats']);
        $cnmts    = $normalizeAssocByKey($data['cnmts']);

        $this->info('Grouping NCAs by titleid...');
        $ncasByTitle = [];

        foreach ($data['ncas'] as $ncaKey => $ncaData) {
            if (!is_array($ncaData)) {
                continue;
            }

            $tid = $normalizeTitleId($ncaData['titleId'] ?? null);
            if ($tid === null) {
                continue;
            }

            $ncasByTitle[$tid][$ncaKey] = $ncaData;
        }

        unset($data['versions'], $data['cheats'], $data['cnmts'], $data['ncas']);

        $this->newLine();
        $this->info('Normalized counts:');
        $this->line('Bases by titleid: ' . count($bases));
        $this->line('Versions by titleid: ' . count($versions));
        $this->line('Cheats by titleid: ' . count($cheats));
        $this->line('CNMTs by titleid: ' . count($cnmts));
        $this->line('NCAs grouped by titleid: ' . count($ncasByTitle));

        $allTitleIds = array_values(array_unique(array_merge(
            array_keys($bases),
            array_keys($versions),
            array_keys($cheats),
            array_keys($cnmts),
            array_keys($ncasByTitle)
        )));

        sort($allTitleIds);

        $this->newLine();
        $this->info('All unique valid titleids: ' . count($allTitleIds));

        if (empty($allTitleIds)) {
            $this->warn('No valid title IDs found.');
            return self::SUCCESS;
        }

        $now = now();
        $rows = [];

        $bar = $this->output->createProgressBar(count($allTitleIds));
        $bar->start();

        foreach ($allTitleIds as $tid) {
            $baseData    = $bases[$tid] ?? null;
            $versionsArr = $versions[$tid] ?? null;
            $cheatsArr   = $cheats[$tid] ?? null;
            $cnmtsArr    = $cnmts[$tid] ?? null;
            $ncasArr     = $ncasByTitle[$tid] ?? null;

            $title = null;
            if (is_array($baseData) && !empty($baseData['name'])) {
                $title = trim((string) $baseData['name']);
                if ($title === '') {
                    $title = null;
                }
            }

            $description = null;
            if (is_array($baseData) && isset($baseData['description'])) {
                $description = trim((string) $baseData['description']);
                $description = $description !== '' ? $description : null;
            }

            $publisher = null;
            if (is_array($baseData) && isset($baseData['publisher'])) {
                $publisher = trim((string) $baseData['publisher']);
                $publisher = $publisher !== '' ? $publisher : null;
            }

            $developer = null;
            if (is_array($baseData) && isset($baseData['developer'])) {
                $developer = trim((string) $baseData['developer']);
                $developer = $developer !== '' ? $developer : null;
            }

            $bannerUrl = null;
            if (is_array($baseData) && isset($baseData['bannerUrl'])) {
                $bannerUrl = trim((string) $baseData['bannerUrl']);
                $bannerUrl = $bannerUrl !== '' ? $bannerUrl : null;
            }

            $iconUrl = null;
            if (is_array($baseData) && isset($baseData['iconUrl'])) {
                $iconUrl = trim((string) $baseData['iconUrl']);
                $iconUrl = $iconUrl !== '' ? $iconUrl : null;
            }

            $categories = null;
            if (is_array($baseData) && array_key_exists('category', $baseData)) {
                $categories = $baseData['category'];
            }

            $releaseDate = null;
            if (is_array($baseData) && !empty($baseData['releaseDate'])) {
                $rawDate = (string) $baseData['releaseDate'];

                if (preg_match('/^\d{8}$/', $rawDate)) {
                    $releaseDate = substr($rawDate, 0, 4) . '-' . substr($rawDate, 4, 2) . '-' . substr($rawDate, 6, 2);
                }
            }

            $rating = null;
            if (is_array($baseData) && array_key_exists('rating', $baseData) && $baseData['rating'] !== null) {
                $rating = is_numeric($baseData['rating']) ? (int) $baseData['rating'] : null;
            }

            $numberOfPlayers = null;
            if (is_array($baseData) && array_key_exists('numberOfPlayers', $baseData) && $baseData['numberOfPlayers'] !== null) {
                $numberOfPlayers = is_numeric($baseData['numberOfPlayers']) ? (int) $baseData['numberOfPlayers'] : null;
            }

            $hasUpdates = false;
            if (is_array($versionsArr)) {
                $hasUpdates = count($versionsArr) > 0;
            }

            $rows[] = [
                'titleid'           => $tid,
                'title'             => $title,
                'has_updates'       => $hasUpdates ? 1 : 0,
                'banner_url'        => $bannerUrl,
                'icon_url'          => $iconUrl,
                'description'       => $description,
                'developer'         => $developer,
                'publisher'         => $publisher,
                'categories'        => is_array($categories) ? json_encode($categories, JSON_UNESCAPED_UNICODE) : null,
                'release_date'      => $releaseDate,
                'rating'            => $rating,
                'number_of_players' => $numberOfPlayers,
                'versions'          => is_array($versionsArr) ? json_encode($versionsArr, JSON_UNESCAPED_UNICODE) : null,
                'cheats'            => is_array($cheatsArr) ? json_encode($cheatsArr, JSON_UNESCAPED_UNICODE) : null,
                'cnmts'             => is_array($cnmtsArr) ? json_encode($cnmtsArr, JSON_UNESCAPED_UNICODE) : null,
                'ncas'              => is_array($ncasArr) ? json_encode($ncasArr, JSON_UNESCAPED_UNICODE) : null,
                'created_at'        => $now,
                'updated_at'        => $now,
            ];

            if (count($rows) >= 1000) {
                DB::table('titledb_entries')->upsert(
                    $rows,
                    ['titleid'],
                    [
                        'title',
                        'has_updates',
                        'banner_url',
                        'icon_url',
                        'description',
                        'developer',
                        'publisher',
                        'categories',
                        'release_date',
                        'rating',
                        'number_of_players',
                        'versions',
                        'cheats',
                        'cnmts',
                        'ncas',
                        'updated_at',
                    ]
                );

                $rows = [];
            }

            $bar->advance();
        }

        if (!empty($rows)) {
            DB::table('titledb_entries')->upsert(
                $rows,
                ['titleid'],
                [
                    'title',
                    'has_updates',
                    'banner_url',
                    'icon_url',
                    'description',
                    'developer',
                    'publisher',
                    'categories',
                    'release_date',
                    'rating',
                    'number_of_players',
                    'versions',
                    'cheats',
                    'cnmts',
                    'ncas',
                    'updated_at',
                ]
            );
        }

        $bar->finish();
        $this->newLine(2);
        $this->info('Successfully synced comprehensive TitleDB metadata.');

        return self::SUCCESS;
    }
}
