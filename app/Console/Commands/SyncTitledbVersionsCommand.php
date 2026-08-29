<?php

namespace App\Console\Commands;

use App\Models\TitledbEntry;
use App\Models\TitledbVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncTitledbVersionsCommand extends Command
{
    protected $signature = 'titledb:sync-versions
                            {--enrich : Também baixa metadados (US.en.json) para títulos sem nome}
                            {--force : Força re-import mesmo sem mudança no ETag}';

    protected $description = 'Sincroniza versions.txt do titledb e opcionalmente enriquece metadados';

    private const VERSIONS_URL  = 'https://raw.githubusercontent.com/blawar/titledb/refs/heads/master/versions.txt';
    private const METADATA_URL  = 'https://raw.githubusercontent.com/blawar/titledb/refs/heads/master/US.en.json';
    private const ETAG_CACHE_KEY = 'titledb_versions_etag';
    private const CHUNK_SIZE     = 500;

    public function handle(): int
    {
        $this->info('Sincronizando titledb versions.txt…');
        $versionsImported = $this->syncVersions();

        if ($versionsImported === null) {
            $this->info('Nenhuma mudança desde a última sincronização (ETag igual).');
        } else {
            $this->info("Importados/atualizados: {$versionsImported} registros.");
        }

        if ($this->option('enrich')) {
            $this->info('Enriquecendo metadados de títulos ausentes…');
            $enriched = $this->enrichMetadata();
            $this->info("Metadados inseridos/atualizados: {$enriched}.");
        }

        return 0;
    }

    private function syncVersions(): ?int
    {
        $force = (bool) $this->option('force');
        $cachedEtag = Cache::get(self::ETAG_CACHE_KEY);

        $headers = ['Accept' => 'text/plain'];
        if ($cachedEtag && !$force) {
            $headers['If-None-Match'] = $cachedEtag;
        }

        try {
            $response = Http::timeout(60)
                ->withHeaders($headers)
                ->get(self::VERSIONS_URL);
        } catch (\Throwable $e) {
            $this->error('Falha ao buscar versions.txt: ' . $e->getMessage());
            Log::error('SyncTitledbVersions: HTTP error', ['error' => $e->getMessage()]);
            return null;
        }

        if ($response->status() === 304) {
            return null;
        }

        if (!$response->successful()) {
            $this->error('HTTP ' . $response->status() . ' ao buscar versions.txt');
            return null;
        }

        $etag = $response->header('ETag');
        if ($etag) {
            Cache::put(self::ETAG_CACHE_KEY, $etag, now()->addDays(7));
        }

        $lines = explode("\n", $response->body());
        $records = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || stripos($line, 'id|') === 0) {
                // skip header or empty
                continue;
            }

            $parts = explode('|', $line);
            if (count($parts) < 1) {
                continue;
            }

            $titleid = strtoupper(trim($parts[0]));
            if (!preg_match('/^[0-9A-F]{16}$/i', $titleid)) {
                continue;
            }

            $versionRaw = isset($parts[2]) ? trim($parts[2]) : '';
            $versionInt = $versionRaw !== '' ? (int) $versionRaw : 0;

            $suffix = substr($titleid, -3);
            if ($suffix === '800') {
                $type        = 'update';
                $baseTitleid = substr_replace($titleid, '000', -3);
            } elseif ($suffix === '000') {
                $type        = 'base';
                $baseTitleid = $titleid;
            } else {
                // DLCs e outros — ignoramos para este índice
                continue;
            }

            $records[] = [
                'titleid'      => $titleid,
                'type'         => $type,
                'version_int'  => $versionInt,
                'base_titleid' => $baseTitleid,
                'created_at'   => now(),
                'updated_at'   => now(),
            ];
        }

        if (empty($records)) {
            $this->warn('Nenhum registro válido no versions.txt.');
            return 0;
        }

        $total = 0;
        foreach (array_chunk($records, self::CHUNK_SIZE) as $chunk) {
            TitledbVersion::upsert(
                $chunk,
                ['titleid'],
                ['type', 'version_int', 'base_titleid', 'updated_at']
            );
            $total += count($chunk);
            $this->getOutput()->write('.');
        }
        $this->newLine();

        Log::info('SyncTitledbVersions: sync concluído', ['total' => $total]);
        return $total;
    }

    /**
     * Baixa US.en.json e atualiza titledb_entries para títulos que ainda não têm nome.
     * Faz streaming line-by-line para não estourar memória.
     */
    private function enrichMetadata(): int
    {
        $this->info('Baixando US.en.json (pode demorar)…');

        try {
            $response = Http::timeout(120)->get(self::METADATA_URL);
        } catch (\Throwable $e) {
            $this->error('Falha ao baixar US.en.json: ' . $e->getMessage());
            return 0;
        }

        if (!$response->successful()) {
            $this->error('HTTP ' . $response->status() . ' ao baixar metadados.');
            return 0;
        }

        $catalog = $response->json();
        if (!is_array($catalog)) {
            $this->error('JSON de metadados inválido.');
            return 0;
        }

        // Apenas enriquecemos titleids que estão no nosso versions index (base games)
        $knownBaseIds = TitledbVersion::where('type', 'base')
            ->pluck('titleid')
            ->map(fn ($id) => strtolower($id))
            ->flip()
            ->all();

        $enriched = 0;
        $batch = [];

        foreach ($catalog as $rawId => $meta) {
            $tid = strtoupper(trim((string) $rawId));
            if (!isset($knownBaseIds[strtolower($tid)])) {
                continue;
            }

            $batch[$tid] = $meta;

            if (count($batch) >= self::CHUNK_SIZE) {
                $enriched += $this->upsertMetadataBatch($batch);
                $batch = [];
                $this->getOutput()->write('.');
            }
        }

        if (!empty($batch)) {
            $enriched += $this->upsertMetadataBatch($batch);
        }

        $this->newLine();
        Log::info('SyncTitledbVersions: enrich concluído', ['enriched' => $enriched]);
        return $enriched;
    }

    private function upsertMetadataBatch(array $batch): int
    {
        $rows = [];
        foreach ($batch as $tid => $meta) {
            $name = trim((string) ($meta['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $rows[] = [
                'titleid'           => strtolower($tid),
                'title'             => $name,
                'description'       => isset($meta['description']) ? (string) $meta['description'] : null,
                'developer'         => isset($meta['developer']) ? (string) $meta['developer'] : null,
                'publisher'         => isset($meta['publisher']) ? (string) $meta['publisher'] : null,
                'icon_url'          => isset($meta['iconUrl']) ? (string) $meta['iconUrl'] : null,
                'banner_url'        => isset($meta['bannerUrl']) ? (string) $meta['bannerUrl'] : null,
                'release_date'      => isset($meta['releaseDate']) ? (string) $meta['releaseDate'] : null,
                'rating'            => isset($meta['rating']) ? (int) $meta['rating'] : null,
                'number_of_players' => isset($meta['numberOfPlayers']) ? (int) $meta['numberOfPlayers'] : null,
                'categories'        => isset($meta['category']) ? json_encode($meta['category']) : null,
                'has_updates'       => false,
                'created_at'        => now(),
                'updated_at'        => now(),
            ];
        }

        if (empty($rows)) {
            return 0;
        }

        TitledbEntry::upsert(
            $rows,
            ['titleid'],
            ['title', 'description', 'developer', 'publisher', 'icon_url', 'banner_url', 'release_date', 'rating', 'number_of_players', 'categories', 'updated_at']
        );

        return count($rows);
    }
}
