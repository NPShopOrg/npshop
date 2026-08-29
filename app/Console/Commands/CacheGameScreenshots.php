<?php

namespace App\Console\Commands;

use App\Models\GameData;
use App\Models\RetroGameMetadata;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class CacheGameScreenshots extends Command
{
    protected $signature = 'games:cache-screenshots
        {--titleid= : Processa apenas um TITLEID específico}
        {--limit=300 : Limite de registros por tabela}
        {--force : Rebaixa e regrava mesmo quando já estiver em site/images}
        {--dry-run : Apenas simula sem gravar}';

    protected $description = 'Baixa screenshots remotos, envia ao B2 e normaliza screenshots_json para paths locais site/images.';

    private const BASE_DIR = 'site/images/screenshots';

    private B2StorageProvider $b2;
    private int $cached = 0;
    private int $skipped = 0;
    private int $failed = 0;

    public function handle(): int
    {
        $this->b2 = app(B2StorageProvider::class);

        $titleId = strtoupper(trim((string) $this->option('titleid')));
        $limit = max(1, (int) $this->option('limit'));
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        $this->info('Iniciando cache de screenshots...');
        $this->line(sprintf('Opções: titleid=%s limit=%d force=%s dry-run=%s', $titleId !== '' ? $titleId : '*', $limit, $force ? 'yes' : 'no', $dryRun ? 'yes' : 'no'));

        $this->processGameData($titleId, $limit, $force, $dryRun);
        $this->processRetroMetadata($titleId, $limit, $force, $dryRun);

        $this->newLine();
        $this->info(sprintf('Concluído. cached=%d skipped=%d failed=%d', $this->cached, $this->skipped, $this->failed));

        return self::SUCCESS;
    }

    private function processGameData(string $titleId, int $limit, bool $force, bool $dryRun): void
    {
        $column = $this->resolveScreenshotColumn('gamedata');
        if ($column === null) {
            $this->warn('Tabela gamedata sem coluna de screenshots (screenshots_json/screenshots).');
            return;
        }

        $q = GameData::query()
            ->select(['titleid', $column])
            ->whereNotNull($column);

        if ($titleId !== '') {
            $q->whereRaw('UPPER(titleid) = ?', [$titleId]);
        }

        $rows = $q->limit($limit)->get();
        foreach ($rows as $row) {
            $normalized = $this->normalizeAndCacheList((string) $row->titleid, $this->asList($row->{$column} ?? null), $force, $dryRun);
            if ($normalized === null) {
                continue;
            }

            if (!$dryRun) {
                $row->{$column} = $normalized;
                $row->save();
            }
        }
    }

    private function processRetroMetadata(string $titleId, int $limit, bool $force, bool $dryRun): void
    {
        $column = $this->resolveScreenshotColumn('retro_game_metadata');
        if ($column === null) {
            $this->warn('Tabela retro_game_metadata sem coluna de screenshots (screenshots_json/screenshots).');
            return;
        }

        $q = RetroGameMetadata::query()
            ->select(['titleid', $column])
            ->whereNotNull($column);

        if ($titleId !== '') {
            $q->whereRaw('UPPER(titleid) = ?', [$titleId]);
        }

        $rows = $q->limit($limit)->get();
        foreach ($rows as $row) {
            $normalized = $this->normalizeAndCacheList((string) $row->titleid, $this->asList($row->{$column} ?? null), $force, $dryRun);
            if ($normalized === null) {
                continue;
            }

            if (!$dryRun) {
                $row->{$column} = $normalized;
                $row->save();
            }
        }
    }

    private function resolveScreenshotColumn(string $table): ?string
    {
        if (Schema::hasColumn($table, 'screenshots_json')) {
            return 'screenshots_json';
        }

        if (Schema::hasColumn($table, 'screenshots')) {
            return 'screenshots';
        }

        return null;
    }

    private function asList($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private function normalizeAndCacheList(string $titleId, $rawList, bool $force, bool $dryRun): ?array
    {
        if (!is_array($rawList) || $titleId === '') {
            return null;
        }

        $out = [];
        foreach ($rawList as $item) {
            $source = $this->extractScreenshotSource($item);
            if ($source === null) {
                $this->failed++;
                continue;
            }

            if (!$force && str_starts_with($source, 'site/images/')) {
                $out[] = $source;
                $this->skipped++;
                continue;
            }

            $cachedPath = $this->cacheOne($titleId, $source, $dryRun);
            if ($cachedPath !== null) {
                $out[] = $cachedPath;
                continue;
            }

            // Mantém original em caso de falha para não perder referência.
            $out[] = $source;
            $this->failed++;
        }

        return array_values(array_unique(array_filter($out)));
    }

    private function extractScreenshotSource($item): ?string
    {
        if (is_string($item)) {
            $item = trim($item);
            return $item !== '' ? $item : null;
        }

        if (!is_array($item)) {
            return null;
        }

        $candidate = $item['url'] ?? $item['image'] ?? $item['path'] ?? null;
        if (is_string($candidate) && trim($candidate) !== '') {
            return trim($candidate);
        }

        $imageId = $item['image_id'] ?? null;
        if (is_string($imageId) && trim($imageId) !== '') {
            return 'https://images.igdb.com/igdb/image/upload/t_screenshot_big/' . trim($imageId) . '.jpg';
        }

        return null;
    }

    private function cacheOne(string $titleId, string $source, bool $dryRun): ?string
    {
        $bytes = $this->download($source);
        if ($bytes === null) {
            return null;
        }

        if (function_exists('getimagesizefromstring') && @getimagesizefromstring($bytes) === false) {
            return null;
        }

        $ext = $this->detectExtension($bytes);
        $hash = sha1($bytes);
        $target = self::BASE_DIR . '/' . strtoupper($titleId) . '/' . $hash . '.' . $ext;

        if ($dryRun) {
            $this->line("[dry-run] {$titleId} => {$target}");
            $this->cached++;
            return $target;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'ss_');
        if ($tmp === false) {
            return null;
        }

        try {
            file_put_contents($tmp, $bytes);
            $ok = $this->b2->uploadLocalFile($tmp, ltrim($target, '/'));
            if (!$ok) {
                return null;
            }
            $this->cached++;
            return $target;
        } finally {
            @unlink($tmp);
        }
    }

    private function download(string $source): ?string
    {
        $url = $this->toDownloadUrl($source);
        if ($url === null) {
            return null;
        }

        try {
            $resp = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'NPShop-Screenshot-Cache/1.0'])
                ->get($url);
            if (!$resp->successful()) {
                return null;
            }
            $body = $resp->body();
            return strlen($body) > 256 ? $body : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function toDownloadUrl(string $source): ?string
    {
        $source = trim($source);
        if ($source === '') {
            return null;
        }

        if (str_starts_with($source, 'http://') || str_starts_with($source, 'https://')) {
            return $source;
        }

        if (str_starts_with($source, '//')) {
            return 'https:' . $source;
        }

        if (str_starts_with($source, 'site/images/')) {
            try {
                return $this->b2->generateCdnUrl($source);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function detectExtension(string $bytes): string
    {
        if (function_exists('getimagesizefromstring')) {
            $meta = @getimagesizefromstring($bytes);
            $mime = $meta['mime'] ?? '';
            return match ($mime) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                default => 'jpg',
            };
        }

        return 'jpg';
    }
}
