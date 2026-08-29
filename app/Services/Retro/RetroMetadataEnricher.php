<?php

namespace App\Services\Retro;

use App\Models\RetroGameMetadata;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class RetroMetadataEnricher
{

    public function enrichByTitleId(string $titleid): array
    {
        $titleid = strtoupper(trim($titleid));
        if (!preg_match('/^[0-9A-F]{16}$/', $titleid)) {
            return ['ok' => false, 'reason' => 'invalid_titleid'];
        }

        $fwd = DB::table('forwarders')->where('id', $titleid)->first();
        if (!$fwd) {
            return ['ok' => false, 'reason' => 'forwarder_not_found'];
        }

        $normalizedName = $this->normalizeForwarderName((string) ($fwd->name ?? ''));
        $consoleCode = strtolower(trim((string) ($fwd->console ?? 'other')));
        $consoleName = $this->consoleDisplayName($consoleCode);
        $currentIconUrl = trim((string) ($fwd->icon_url ?? ''));
        $fallbackCover = $this->isValidUrl($currentIconUrl) ? $currentIconUrl : $this->fallbackLocalCoverPath($titleid);

        $payload = [
            'titleid' => $titleid,
            'normalized_name' => $normalizedName,
            'console_code' => $consoleCode,
            'console_name' => $consoleName,
            'region' => (string) ($fwd->region ?? '') ?: null,
            'summary' => null,
            'genre' => null,
            'developer' => null,
            'publisher' => null,
            'release_year' => null,
            'cover_url' => $fallbackCover,
            'screenshots_json' => null,
            'source' => 'forwarders',
            'source_id' => null,
            'match_score' => 35,
            'last_synced_at' => now(),
            'raw_json' => null,
            'updated_at' => now(),
        ];

        $igdb = $this->fetchIgdbMetadata($titleid, $normalizedName, $consoleCode);
        if ($igdb['ok']) {
            $meta = $igdb['data'];
            $payload['summary'] = $meta['summary'] ?? null;
            $payload['genre'] = $meta['genre'] ?? null;
            $payload['developer'] = $meta['developer'] ?? null;
            $payload['publisher'] = $meta['publisher'] ?? null;
            $payload['release_year'] = $meta['release_year'] ?? null;
            $payload['cover_url'] = $payload['cover_url'] ?: ($meta['cover_url'] ?? null);
            $payload['screenshots_json'] = $meta['screenshots_json'] ?? null;
            $payload['source'] = 'igdb';
            $payload['source_id'] = (string) ($meta['source_id'] ?? '');
            $payload['match_score'] = (int) ($meta['match_score'] ?? 70);
            $payload['raw_json'] = $meta['raw_json'] ?? null;
        }

        if (is_array($payload['screenshots_json'])) {
            $payload['screenshots_json'] = json_encode($payload['screenshots_json'], JSON_UNESCAPED_UNICODE);
        }
        if (is_array($payload['raw_json'])) {
            $payload['raw_json'] = json_encode($payload['raw_json'], JSON_UNESCAPED_UNICODE);
        }

        RetroGameMetadata::query()->upsert([$payload], ['titleid'], [
            'normalized_name',
            'console_code',
            'console_name',
            'region',
            'summary',
            'genre',
            'developer',
            'publisher',
            'release_year',
            'cover_url',
            'screenshots_json',
            'source',
            'source_id',
            'match_score',
            'last_synced_at',
            'raw_json',
            'updated_at',
        ]);

        return ['ok' => true, 'source' => $payload['source'], 'titleid' => $titleid];
    }

    private function isValidUrl(?string $url): bool
    {
        $url = trim((string) $url);

        return $url !== '' && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    private function normalizeForwarderName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return 'Unknown';
        }

        // Remove sufixos de console: "Game Name [psx]"
        $name = preg_replace('/\s*\[[^\]]+\]\s*$/', '', $name) ?? $name;
        // Remove titleid legado dentro do nome: "... [0510....]"
        $name = preg_replace('/\s*\[[0-9A-Fa-f]{16}\]\s*$/', '', $name) ?? $name;
        $name = preg_replace('/\s+/', ' ', $name) ?? $name;

        return trim($name) !== '' ? trim($name) : 'Unknown';
    }

    private function consoleDisplayName(string $code): string
    {
        $map = [
            'nes' => 'NES',
            'snes' => 'SNES',
            'n64' => 'Nintendo 64',
            'gb' => 'Game Boy',
            'gbc' => 'Game Boy Color',
            'gba' => 'Game Boy Advance',
            'nds' => 'Nintendo DS',
            '3ds' => 'Nintendo 3DS',
            'psx' => 'PlayStation',
            'psp' => 'PlayStation Portable',
            'pspm' => 'PlayStation Mini',
            'sg' => 'SG-1000',
            'sms' => 'Master System',
            'megadrive' => 'Mega Drive',
            '32x' => 'Sega 32X',
            'scd' => 'Sega CD',
            'saturn' => 'Sega Saturn',
            'sdc' => 'Dreamcast',
            'gg' => 'Game Gear',
            'a26' => 'Atari 2600',
            'a78' => 'Atari 7800',
            'jag' => 'Atari Jaguar',
            'c64' => 'Commodore 64',
            'ngeo' => 'Neo Geo',
            'tg16' => 'TurboGrafx-16',
            'other' => 'Outros',
        ];

        return $map[$code] ?? strtoupper($code);
    }

    private function fetchIgdbMetadata(string $titleid, string $name, string $consoleCode): array
    {
        $clientId = trim((string) config('services.igdb.client_id'));
        $clientSecret = trim((string) config('services.igdb.client_secret'));
        if ($clientId === '' || $clientSecret === '') {
            return ['ok' => false, 'reason' => 'igdb_not_configured'];
        }

        $token = $this->getIgdbToken($clientId, $clientSecret);
        if (!$token) {
            return ['ok' => false, 'reason' => 'igdb_auth_failed'];
        }

        $platformFilter = $this->igdbPlatformFilter($consoleCode);
        $escaped = str_replace('"', '\"', $name);

        $query = "fields name,summary,storyline,first_release_date,aggregated_rating,aggregated_rating_count,total_rating,total_rating_count,genres.name,game_modes.name,themes.name,player_perspectives.name,franchises.name,collection.name,involved_companies.company.name,involved_companies.publisher,involved_companies.developer,cover.image_id,screenshots.image_id,platforms.name;\n";
        $query .= "search \"{$escaped}\";\n";
        if ($platformFilter !== '') {
            $query .= "where {$platformFilter};\n";
        }
        $query .= "limit 1;";

        try {
            $resp = Http::timeout(15)
                ->withHeaders([
                    'Client-ID' => $clientId,
                    'Authorization' => 'Bearer ' . $token,
                    'Accept' => 'application/json',
                ])
                ->withBody($query, 'text/plain')
                ->post('https://api.igdb.com/v4/games');

            if (!$resp->successful()) {
                return ['ok' => false, 'reason' => 'igdb_http_' . $resp->status()];
            }

            $arr = $resp->json();
            if (!is_array($arr) || empty($arr[0]) || !is_array($arr[0])) {
                return ['ok' => false, 'reason' => 'igdb_no_match'];
            }

            $g = $arr[0];
            $genre = null;
            if (!empty($g['genres']) && is_array($g['genres'])) {
                $genre = collect($g['genres'])->pluck('name')->filter()->take(3)->implode(', ');
            }

            $gameModes = !empty($g['game_modes']) && is_array($g['game_modes'])
                ? collect($g['game_modes'])->pluck('name')->filter()->take(4)->values()->all()
                : [];

            $themes = !empty($g['themes']) && is_array($g['themes'])
                ? collect($g['themes'])->pluck('name')->filter()->take(4)->values()->all()
                : [];

            $perspectives = !empty($g['player_perspectives']) && is_array($g['player_perspectives'])
                ? collect($g['player_perspectives'])->pluck('name')->filter()->take(3)->values()->all()
                : [];

            $platformNames = !empty($g['platforms']) && is_array($g['platforms'])
                ? collect($g['platforms'])->pluck('name')->filter()->take(4)->values()->all()
                : [];

            $franchises = !empty($g['franchises']) && is_array($g['franchises'])
                ? collect($g['franchises'])->pluck('name')->filter()->take(2)->values()->all()
                : [];

            $collectionName = trim((string) data_get($g, 'collection.name', '')) ?: null;

            $developer = null;
            $publisher = null;
            if (!empty($g['involved_companies']) && is_array($g['involved_companies'])) {
                foreach ($g['involved_companies'] as $c) {
                    $cname = (string) data_get($c, 'company.name', '');
                    if ($cname === '') {
                        continue;
                    }
                    if (($c['developer'] ?? false) && !$developer) {
                        $developer = $cname;
                    }
                    if (($c['publisher'] ?? false) && !$publisher) {
                        $publisher = $cname;
                    }
                }
            }

            $cover = null;
            $coverId = (string) data_get($g, 'cover.image_id', '');
            if ($coverId !== '') {
                $cover = "https://images.igdb.com/igdb/image/upload/t_cover_big/{$coverId}.jpg";
            }

            $screens = [];
            if (!empty($g['screenshots']) && is_array($g['screenshots'])) {
                foreach (array_slice($g['screenshots'], 0, 4) as $s) {
                    $sid = (string) ($s['image_id'] ?? '');
                    if ($sid !== '') {
                        $screens[] = "https://images.igdb.com/igdb/image/upload/t_screenshot_big/{$sid}.jpg";
                    }
                }
            }

            $releaseYear = null;
            $ts = (int) ($g['first_release_date'] ?? 0);
            if ($ts > 0) {
                $releaseYear = (int) date('Y', $ts);
            }

            $storyline = trim((string) ($g['storyline'] ?? '')) ?: null;
            $aggregatedRating = is_numeric($g['aggregated_rating'] ?? null) ? round((float) $g['aggregated_rating'], 1) : null;
            $aggregatedRatingCount = is_numeric($g['aggregated_rating_count'] ?? null) ? (int) $g['aggregated_rating_count'] : null;
            $totalRating = is_numeric($g['total_rating'] ?? null) ? round((float) $g['total_rating'], 1) : null;
            $totalRatingCount = is_numeric($g['total_rating_count'] ?? null) ? (int) $g['total_rating_count'] : null;

            $localized = $this->resolvePortugueseLocalization(
                clientId: $clientId,
                token: $token,
                gameId: (int) ($g['id'] ?? 0),
                fallbackName: (string) ($g['name'] ?? ''),
                fallbackSummary: (string) ($g['summary'] ?? '')
            );

            $translatedSummary = $this->translateToPortugueseIfNeeded(
                originalText: (string) ($g['summary'] ?? ''),
                localizedText: (string) ($localized['summary'] ?? ''),
                cacheKey: "igdb-summary-{$titleid}"
            );

            $translatedStoryline = $this->translateToPortugueseIfNeeded(
                originalText: (string) ($g['storyline'] ?? ''),
                localizedText: '',
                cacheKey: "igdb-storyline-{$titleid}"
            );

            return [
                'ok' => true,
                'data' => [
                    'source_id' => (string) ($g['id'] ?? ''),
                    'summary' => $translatedSummary
                        ?: ((string) ($localized['summary'] ?? '') ?: ((string) ($g['summary'] ?? '') ?: null)),
                    'storyline' => $translatedStoryline ?: $storyline,
                    'genre' => $genre ?: null,
                    'developer' => $developer,
                    'publisher' => $publisher,
                    'release_year' => $releaseYear,
                    'cover_url' => $this->persistRemoteImage($cover, "retro/metadata/{$consoleCode}", "{$titleid}-cover.jpg"),
                    'screenshots_json' => $this->persistScreenshots($screens, $consoleCode, $titleid),
                    'match_score' => 80,
                    'raw_json' => array_merge($g, [
                        '_localized_name' => $localized['name'] ?? null,
                        '_localized_summary' => $localized['summary'] ?? null,
                        '_translated_summary_pt' => $translatedSummary,
                        '_translated_storyline_pt' => $translatedStoryline,
                        '_storyline' => $storyline,
                        '_aggregated_rating' => $aggregatedRating,
                        '_aggregated_rating_count' => $aggregatedRatingCount,
                        '_total_rating' => $totalRating,
                        '_total_rating_count' => $totalRatingCount,
                        '_game_modes' => $gameModes,
                        '_themes' => $themes,
                        '_player_perspectives' => $perspectives,
                        '_platform_names' => $platformNames,
                        '_franchises' => $franchises,
                        '_collection_name' => $collectionName,
                    ]),
                ],
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'reason' => 'igdb_exception'];
        }
    }

    private function getIgdbToken(string $clientId, string $clientSecret): ?string
    {
        return Cache::remember('igdb_access_token', now()->addMinutes(50), function () use ($clientId, $clientSecret) {
            try {
                $resp = Http::asForm()->timeout(12)->post('https://id.twitch.tv/oauth2/token', [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'grant_type' => 'client_credentials',
                ]);
                if (!$resp->successful()) {
                    return null;
                }
                return (string) data_get($resp->json(), 'access_token', '') ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        });
    }

    private function translateToPortugueseIfNeeded(string $originalText, string $localizedText, string $cacheKey): ?string
    {
        $originalText = trim($originalText);
        $localizedText = trim($localizedText);

        if ($originalText === '') {
            return null;
        }

        if ($localizedText !== '' && $localizedText !== $originalText) {
            return $localizedText;
        }

        $baseUrl = trim((string) config('services.translation.base_url'));
        if ($baseUrl === '') {
            return null;
        }

        return Cache::remember("retro-translate-{$cacheKey}-ptbr", now()->addDays(30), function () use ($baseUrl, $originalText) {
            try {
                $payload = [
                    'q' => $originalText,
                    'source' => 'en',
                    'target' => 'pt',
                    'format' => 'text',
                ];

                $apiKey = trim((string) config('services.translation.api_key'));
                if ($apiKey !== '') {
                    $payload['api_key'] = $apiKey;
                }

                $resp = Http::timeout(20)
                    ->acceptJson()
                    ->asJson()
                    ->post(rtrim($baseUrl, '/') . '/translate', $payload);

                if (!$resp->successful()) {
                    return null;
                }

                $translated = trim((string) data_get($resp->json(), 'translatedText', ''));
                return $translated !== '' ? $translated : null;
            } catch (\Throwable $e) {
                Log::warning('Retro metadata translation fallback failed.', [
                    'base_url' => $baseUrl,
                    'message' => $e->getMessage(),
                ]);

                return null;
            }
        });
    }

    private function igdbPlatformFilter(string $consoleCode): string
    {
        // IDs de plataforma do IGDB.
        $map = [
            'nes' => [18],
            'snes' => [19],
            'n64' => [4],
            'gb' => [33],
            'gbc' => [22],
            'gba' => [24],
            'nds' => [20],
            '3ds' => [37],
            'psx' => [7],
            'psp' => [38],
            'pspm' => [38],
            'sg' => [84],
            'sms' => [64],
            'megadrive' => [29],
            '32x' => [30],
            'scd' => [78],
            'saturn' => [32],
            'sdc' => [23],
            'gg' => [35],
            'a26' => [59],
            'a78' => [60],
            'jag' => [62],
            'c64' => [15],
            'ngeo' => [12],
            'tg16' => [86],
        ];

        $ids = $map[$consoleCode] ?? [];
        if (empty($ids)) {
            return '';
        }

        $platforms = implode(',', array_map(fn ($i) => (int) $i, $ids));
        return "platforms = ({$platforms})";
    }

    private function resolvePortugueseLocalization(
        string $clientId,
        string $token,
        int $gameId,
        string $fallbackName,
        string $fallbackSummary
    ): array {
        $fallback = [
            'name' => trim($fallbackName) !== '' ? trim($fallbackName) : null,
            'summary' => trim($fallbackSummary) !== '' ? trim($fallbackSummary) : null,
        ];

        if ($gameId <= 0) {
            return $fallback;
        }

        try {
            $languageIds = $this->igdbPortugueseLanguageIds($clientId, $token);
            if (!empty($languageIds)) {
                $local = $this->queryGameLocalizationsByLanguage($clientId, $token, $gameId, $languageIds);
                if (($local['name'] ?? null) || ($local['summary'] ?? null)) {
                    return [
                        'name' => $local['name'] ?? $fallback['name'],
                        'summary' => $local['summary'] ?? $fallback['summary'],
                    ];
                }
            }

            $local = $this->queryGameLocalizationsAnyPt($clientId, $token, $gameId);
            if (($local['name'] ?? null) || ($local['summary'] ?? null)) {
                return [
                    'name' => $local['name'] ?? $fallback['name'],
                    'summary' => $local['summary'] ?? $fallback['summary'],
                ];
            }
        } catch (\Throwable $e) {
            // Mantém fallback silencioso para não bloquear enriquecimento.
        }

        return $fallback;
    }

    private function igdbPortugueseLanguageIds(string $clientId, string $token): array
    {
        return Cache::remember('igdb_portuguese_language_ids', now()->addDay(), function () use ($clientId, $token) {
            $query = "fields id,name,locale,native_name;\n";
            $query .= "where locale = \"pt\" | locale = \"pt-BR\";\n";
            $query .= "limit 10;";

            $resp = Http::timeout(12)
                ->withHeaders([
                    'Client-ID' => $clientId,
                    'Authorization' => 'Bearer ' . $token,
                    'Accept' => 'application/json',
                ])
                ->withBody($query, 'text/plain')
                ->post('https://api.igdb.com/v4/languages');

            if (!$resp->successful()) {
                return [];
            }

            $rows = $resp->json();
            if (!is_array($rows)) {
                return [];
            }

            return collect($rows)
                ->pluck('id')
                ->filter(fn ($v) => is_numeric($v))
                ->map(fn ($v) => (int) $v)
                ->unique()
                ->values()
                ->all();
        });
    }

    private function queryGameLocalizationsByLanguage(string $clientId, string $token, int $gameId, array $languageIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $languageIds), fn ($v) => $v > 0));
        if (empty($ids)) {
            return [];
        }

        $idsCsv = implode(',', $ids);
        $query = "fields name,summary,language,region;\n";
        $query .= "where game = {$gameId} & language = ({$idsCsv});\n";
        $query .= "limit 20;";

        $resp = Http::timeout(12)
            ->withHeaders([
                'Client-ID' => $clientId,
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ])
            ->withBody($query, 'text/plain')
            ->post('https://api.igdb.com/v4/game_localizations');

        if (!$resp->successful()) {
            return [];
        }

        $rows = $resp->json();
        if (!is_array($rows)) {
            return [];
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $summary = trim((string) ($row['summary'] ?? ''));
            if ($name !== '' || $summary !== '') {
                return [
                    'name' => $name !== '' ? $name : null,
                    'summary' => $summary !== '' ? $summary : null,
                ];
            }
        }

        return [];
    }

    private function queryGameLocalizationsAnyPt(string $clientId, string $token, int $gameId): array
    {
        $query = "fields name,summary,language.name,language.locale,region.name;\n";
        $query .= "where game = {$gameId};\n";
        $query .= "limit 50;";

        $resp = Http::timeout(12)
            ->withHeaders([
                'Client-ID' => $clientId,
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ])
            ->withBody($query, 'text/plain')
            ->post('https://api.igdb.com/v4/game_localizations');

        if (!$resp->successful()) {
            return [];
        }

        $rows = $resp->json();
        if (!is_array($rows)) {
            return [];
        }

        $isPtLocale = static function (string $value): bool {
            $v = mb_strtolower(trim($value));
            return $v !== '' && (str_starts_with($v, 'pt') || str_contains($v, 'portugu'));
        };

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $locale = (string) data_get($row, 'language.locale', '');
            $langName = (string) data_get($row, 'language.name', '');
            $regionName = (string) data_get($row, 'region.name', '');
            if (!($isPtLocale($locale) || $isPtLocale($langName) || $isPtLocale($regionName))) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? ''));
            $summary = trim((string) ($row['summary'] ?? ''));
            if ($name !== '' || $summary !== '') {
                return [
                    'name' => $name !== '' ? $name : null,
                    'summary' => $summary !== '' ? $summary : null,
                ];
            }
        }

        return [];
    }

    private function fallbackLocalCoverPath(string $titleid): ?string
    {
        $disk = Storage::disk('public');
        $path = "site/images/{$titleid}.jpg";
        if ($disk->exists($path)) {
            return '/storage/' . $path;
        }
        return null;
    }

    private function persistScreenshots(array $urls, string $consoleCode, string $titleid): ?array
    {
        if (empty($urls)) {
            return null;
        }

        $saved = [];
        $i = 1;
        foreach ($urls as $u) {
            $p = $this->persistRemoteImage((string) $u, "retro/metadata/{$consoleCode}", "{$titleid}-ss{$i}.jpg");
            if ($p) {
                $saved[] = $p;
            }
            $i++;
        }

        return !empty($saved) ? $saved : null;
    }

    private function persistRemoteImage(?string $url, string $dir, string $fileName): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return null;
        }

        $safeFile = strtolower(preg_replace('/[^a-zA-Z0-9._-]+/', '-', $fileName) ?? 'img.jpg');
        $safeFile = trim($safeFile, '-');
        if ($safeFile === '') {
            $safeFile = 'img.jpg';
        }
        if (!str_ends_with($safeFile, '.jpg') && !str_ends_with($safeFile, '.jpeg')) {
            $safeFile .= '.jpg';
        }

        $disk = Storage::disk('public');
        $dir = trim($dir, '/');
        if (!$disk->exists($dir)) {
            $disk->makeDirectory($dir);
        }
        $path = "{$dir}/{$safeFile}";
        if ($disk->exists($path) && (int) $disk->size($path) > 1024) {
            return '/storage/' . $path;
        }

        try {
            $resp = Http::timeout(20)->connectTimeout(8)->get($url);
            if (!$resp->successful()) {
                return null;
            }
            $bytes = $resp->body();
            if (!is_string($bytes) || $bytes === '') {
                return null;
            }
            $jpg = $this->toJpeg($bytes);
            if ($jpg === null) {
                return null;
            }
            $disk->put($path, $jpg);
            return '/storage/' . $path;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function toJpeg(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (!$img) {
            return null;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);

        ob_start();
        imagejpeg($canvas, null, 88);
        $jpg = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($img);

        return is_string($jpg) && $jpg !== '' ? $jpg : null;
    }
}
