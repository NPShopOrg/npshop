<?php

namespace App\Services;

use App\Models\Game;
use App\Models\RetroGameMetadata;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SwitchIgdbEnricher
{
    public function enrichByTitleId(string $titleid): array
    {
        $titleid = strtoupper(trim($titleid));
        if (!preg_match('/^[0-9A-F]{16}$/', $titleid)) {
            return ['ok' => false, 'reason' => 'invalid_titleid'];
        }

        $game = Game::query()
            ->with(['gameData'])
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
            ->where('status', 'active')
            ->orderByRaw("COALESCE(title, '') ASC")
            ->first();

        if (!$game) {
            return ['ok' => false, 'reason' => 'game_not_found'];
        }

        $name = $this->resolveName($game);
        if ($name === '') {
            return ['ok' => false, 'reason' => 'missing_name'];
        }

        $igdb = $this->fetchIgdbMetadata($titleid, $name);
        if (!($igdb['ok'] ?? false)) {
            return $igdb;
        }

        $meta = $igdb['data'];
        $payload = [
            'titleid' => $titleid,
            'normalized_name' => $meta['localized_name'] ?? $name,
            'console_code' => 'switch',
            'console_name' => 'Nintendo Switch',
            'region' => trim((string) ($game->eshop_region ?? '')) ?: 'US',
            'summary' => $meta['summary'] ?? null,
            'genre' => $meta['genre'] ?? null,
            'developer' => $meta['developer'] ?? null,
            'publisher' => $meta['publisher'] ?? ($game->gameData?->publisher ?? null),
            'release_year' => $meta['release_year'] ?? null,
            'cover_url' => $meta['cover_url'] ?? null,
            'screenshots_json' => $meta['screenshots_json'] ?? null,
            'source' => 'igdb',
            'source_id' => (string) ($meta['source_id'] ?? ''),
            'match_score' => (int) ($meta['match_score'] ?? 80),
            'last_synced_at' => now(),
            'raw_json' => $meta['raw_json'] ?? null,
            'updated_at' => now(),
        ];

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

        $resolvedAgeRating = $this->normalizeAgeRating((string) ($meta['age_rating'] ?? ''));
        if ($resolvedAgeRating !== null) {
            DB::table('games')
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
                ->update([
                    'age_rating' => $resolvedAgeRating,
                    'updated_at' => now(),
                ]);

            DB::table('gamedata')
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
                ->update(['age_rating' => $resolvedAgeRating]);
        }

        return ['ok' => true, 'source' => 'igdb', 'titleid' => $titleid];
    }

    private function resolveName(Game $game): string
    {
        $eshopTitle = DB::table('eshop_titles')
            ->where('nsuid', (string) ($game->eshop_nsuid ?? ''))
            ->value('title');

        $candidates = [
            (string) ($game->title ?? ''),
            (string) ($game->gameData?->name ?? ''),
            (string) ($eshopTitle ?? ''),
            (string) ($game->filename ?? ''),
        ];

        foreach ($candidates as $candidate) {
            $clean = trim((string) preg_replace('/\s+/', ' ', $candidate));
            if ($clean !== '') {
                return $this->normalizeName($clean);
            }
        }

        return '';
    }

    private function normalizeName(string $name): string
    {
        $name = preg_replace('/\[[^\]]+\]/', ' ', $name) ?? $name;
        $name = preg_replace('/\((base|update|dlc)[^)]*\)/i', ' ', $name) ?? $name;
        $name = preg_replace('/\b(v|ver(?:sion)?)\s*\d+(\.\d+)*\b/i', ' ', $name) ?? $name;
        $name = preg_replace('/\s+/', ' ', $name) ?? $name;

        return trim($name);
    }

    private function fetchIgdbMetadata(string $titleid, string $name): array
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

        $escaped = str_replace('"', '\"', $name);
        $query = "fields name,summary,storyline,first_release_date,aggregated_rating,aggregated_rating_count,total_rating,total_rating_count,genres.name,game_modes.name,themes.name,player_perspectives.name,franchises.name,collection.name,involved_companies.company.name,involved_companies.publisher,involved_companies.developer,cover.image_id,screenshots.image_id,platforms.name;\n";
        $query = "fields name,summary,storyline,first_release_date,aggregated_rating,aggregated_rating_count,total_rating,total_rating_count,genres.name,game_modes.name,themes.name,player_perspectives.name,franchises.name,collection.name,involved_companies.company.name,involved_companies.publisher,involved_companies.developer,cover.image_id,screenshots.image_id,platforms.name,age_ratings.rating,age_ratings.category;\n";
        $query .= "search \"{$escaped}\";\n";
        $query .= "where platforms = (130);\n";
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
            $genre = !empty($g['genres']) && is_array($g['genres'])
                ? collect($g['genres'])->pluck('name')->filter()->take(3)->implode(', ')
                : null;

            $developer = null;
            $publisher = null;
            if (!empty($g['involved_companies']) && is_array($g['involved_companies'])) {
                foreach ($g['involved_companies'] as $company) {
                    $cname = (string) data_get($company, 'company.name', '');
                    if ($cname === '') {
                        continue;
                    }
                    if (($company['developer'] ?? false) && !$developer) {
                        $developer = $cname;
                    }
                    if (($company['publisher'] ?? false) && !$publisher) {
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
                foreach (array_slice($g['screenshots'], 0, 6) as $s) {
                    $sid = (string) ($s['image_id'] ?? '');
                    if ($sid !== '') {
                        $screens[] = "https://images.igdb.com/igdb/image/upload/t_screenshot_big/{$sid}.jpg";
                    }
                }
            }

            $summary = trim((string) ($g['summary'] ?? ''));
            $storyline = trim((string) ($g['storyline'] ?? ''));
            $localized = $this->resolvePortugueseLocalization(
                clientId: $clientId,
                token: $token,
                gameId: (int) ($g['id'] ?? 0),
                fallbackName: (string) ($g['name'] ?? $name),
                fallbackSummary: $summary !== '' ? $summary : $storyline
            );

            $releaseYear = null;
            $ts = (int) ($g['first_release_date'] ?? 0);
            if ($ts > 0) {
                $releaseYear = (int) date('Y', $ts);
            }

            $score = is_numeric($g['aggregated_rating'] ?? null)
                ? (int) round((float) $g['aggregated_rating'])
                : (is_numeric($g['total_rating'] ?? null) ? (int) round((float) $g['total_rating']) : null);

            return [
                'ok' => true,
                'data' => [
                    'localized_name' => $localized['name'] ?? $name,
                    'summary' => $localized['summary'] ?? ($summary !== '' ? $summary : $storyline),
                    'genre' => $genre,
                    'developer' => $developer,
                    'publisher' => $publisher,
                    'release_year' => $releaseYear,
                    'cover_url' => $cover,
                    'screenshots_json' => $screens,
                    'source_id' => (string) ($g['id'] ?? ''),
                    'match_score' => max(70, min(100, $score ?? 80)),
                    'age_rating' => $this->normalizeIgdbAgeRating($g['age_ratings'] ?? [], $genre),
                    'raw_json' => $g,
                ],
            ];
        } catch (\Throwable) {
            return ['ok' => false, 'reason' => 'igdb_exception'];
        }
    }

    private function normalizeIgdbAgeRating(array $ageRatings, ?string $genre): ?string
    {
        foreach ($ageRatings as $item) {
            $category = (int) ($item['category'] ?? 0); // ESRB=1, PEGI=2
            $rating = (int) ($item['rating'] ?? 0);

            if ($category === 1) { // ESRB
                if ($rating === 7) return '18+';
                if ($rating === 6) return '16+';
                if ($rating === 5) return '14+';
                if ($rating === 4) return '10+';
                if ($rating === 3 || $rating === 2 || $rating === 1) return 'L';
            }

            if ($category === 2) { // PEGI
                if ($rating >= 5) return '18+';
                if ($rating === 4) return '16+';
                if ($rating === 3) return '12+';
                if ($rating === 2) return '10+';
                if ($rating === 1) return 'L';
            }
        }

        $genreText = strtolower(trim((string) $genre));
        if ($genreText !== '' && (
            str_contains($genreText, 'horror')
            || str_contains($genreText, 'terror')
            || str_contains($genreText, 'adult')
            || str_contains($genreText, 'erotic')
        )) {
            return '18+';
        }

        return null;
    }

    private function normalizeAgeRating(string $value): ?string
    {
        $normalized = strtoupper(trim($value));
        if ($normalized === '') {
            return null;
        }
        if ($normalized === 'LIVRE') {
            $normalized = 'L';
        }

        return in_array($normalized, ['L', '10+', '12+', '14+', '16+', '18+'], true)
            ? $normalized
            : null;
    }

    private function getIgdbToken(string $clientId, string $clientSecret): ?string
    {
        return Cache::remember('igdb_access_token', now()->addMinutes(50), function () use ($clientId, $clientSecret) {
            $resp = Http::asForm()->timeout(15)->post('https://id.twitch.tv/oauth2/token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'grant_type' => 'client_credentials',
            ]);

            if (!$resp->successful()) {
                return null;
            }

            return $resp->json('access_token');
        });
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
        } catch (\Throwable) {
        }

        return $fallback;
    }

    private function igdbPortugueseLanguageIds(string $clientId, string $token): array
    {
        return Cache::remember('igdb_portuguese_language_ids', now()->addDay(), function () use ($clientId, $token) {
            $query = "fields id,name,native_name,locale; where locale = (\"pt_PT\",\"pt_BR\") | name = \"Portuguese\"; limit 10;";
            $resp = Http::timeout(15)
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

            return collect($resp->json())
                ->pluck('id')
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        });
    }

    private function queryGameLocalizationsByLanguage(string $clientId, string $token, int $gameId, array $languageIds): array
    {
        $ids = implode(',', array_map(fn ($id) => (int) $id, $languageIds));
        $query = "fields name,region.name,cover.image_id; where game = {$gameId} & language = ({$ids}); limit 5;";

        $resp = Http::timeout(15)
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

        $row = collect($resp->json())->first();
        if (!is_array($row)) {
            return [];
        }

        return [
            'name' => trim((string) ($row['name'] ?? '')) ?: null,
            'summary' => null,
        ];
    }
}
