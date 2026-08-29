<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GameAgeRatingResolver
{
    private array $titleCache = [];
    private array $nsuidCache = [];
    private ?bool $hasEshopTitlesTable = null;
    private ?bool $hasEshopAgeRatingColumn = null;

    public function resolveForTitle(string $titleId, ?string $eshopNsuid = null): ?string
    {
        $normalizedTitleId = strtoupper(trim($titleId));
        if ($normalizedTitleId === '') {
            return null;
        }

        if (array_key_exists($normalizedTitleId, $this->titleCache)) {
            return $this->titleCache[$normalizedTitleId];
        }

        $resolved = null;

        $normalizedNsuid = trim((string) $eshopNsuid);
        if ($normalizedNsuid !== '') {
            $resolved = $this->resolveFromEshop($normalizedNsuid);
        }

        if ($resolved === null) {
            $resolved = $this->normalizeAgeRating((string) DB::table('gamedata')
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$normalizedTitleId])
                ->value('age_rating'));
        }

        if ($resolved === null) {
            $resolved = $this->resolveFromRetroIgdb($normalizedTitleId);
        }

        if ($resolved === null) {
            $numeric = (int) DB::table('gamedata')
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$normalizedTitleId])
                ->value('rating');
            $resolved = $this->mapNumericRating($numeric);
        }

        $this->titleCache[$normalizedTitleId] = $resolved;

        return $resolved;
    }

    private function resolveFromEshop(string $nsuid): ?string
    {
        if (!$this->eshopHasAgeRatingColumn()) {
            return null;
        }

        if (array_key_exists($nsuid, $this->nsuidCache)) {
            return $this->nsuidCache[$nsuid];
        }

        $rows = DB::table('eshop_titles')
            ->where('nsuid', $nsuid)
            ->select(['region', 'age_rating'])
            ->get();

        $best = null;
        foreach ($rows as $row) {
            $rating = $this->normalizeAgeRating((string) ($row->age_rating ?? ''));
            if ($rating === null) {
                continue;
            }

            $region = strtoupper(trim((string) ($row->region ?? '')));
            if ($region === 'BR') {
                $best = $rating;
                break;
            }

            if ($best === null || $region === 'US') {
                $best = $rating;
            }
        }

        $this->nsuidCache[$nsuid] = $best;
        return $best;
    }

    private function resolveFromRetroIgdb(string $titleId): ?string
    {
        $row = DB::table('retro_game_metadata')
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->select(['raw_json', 'genre'])
            ->first();

        if (!$row) {
            return null;
        }

        $rawJson = $row->raw_json;
        $decoded = is_array($rawJson) ? $rawJson : json_decode((string) $rawJson, true);
        if (!is_array($decoded)) {
            return $this->inferFromGenre((string) ($row->genre ?? ''));
        }

        $ageRatings = $decoded['age_ratings'] ?? [];
        if (is_array($ageRatings)) {
            foreach ($ageRatings as $item) {
                $category = (int) ($item['category'] ?? 0); // ESRB=1, PEGI=2
                $rating = (int) ($item['rating'] ?? 0);

                if ($category === 1) {
                    if ($rating === 7) return '18+';
                    if ($rating === 6) return '16+';
                    if ($rating === 5) return '14+';
                    if ($rating === 4) return '10+';
                    if (in_array($rating, [1, 2, 3], true)) return 'L';
                }

                if ($category === 2) {
                    if ($rating >= 5) return '18+';
                    if ($rating === 4) return '16+';
                    if ($rating === 3) return '12+';
                    if ($rating === 2) return '10+';
                    if ($rating === 1) return 'L';
                }
            }
        }

        return $this->inferFromGenre((string) ($row->genre ?? ''));
    }

    private function inferFromGenre(string $genre): ?string
    {
        $text = strtolower(trim($genre));
        if ($text === '') {
            return null;
        }

        foreach (['adult', 'adults only', '18+', 'mature', 'horror', 'terror', 'erotic', 'sexual', 'nsfw', 'gore', 'violent', 'violence'] as $keyword) {
            if (str_contains($text, $keyword)) {
                return '18+';
            }
        }

        return null;
    }

    private function mapNumericRating(int $value): ?string
    {
        if ($value >= 18) return '18+';
        if ($value >= 16) return '16+';
        if ($value >= 14) return '14+';
        if ($value >= 12) return '12+';
        if ($value >= 10) return '10+';
        if ($value > 0) return 'L';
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
        return in_array($normalized, ['L', '10+', '12+', '14+', '16+', '18+'], true) ? $normalized : null;
    }

    private function eshopHasAgeRatingColumn(): bool
    {
        if ($this->hasEshopTitlesTable === null) {
            $this->hasEshopTitlesTable = Schema::hasTable('eshop_titles');
        }
        if (!$this->hasEshopTitlesTable) {
            return false;
        }
        if ($this->hasEshopAgeRatingColumn === null) {
            $this->hasEshopAgeRatingColumn = Schema::hasColumn('eshop_titles', 'age_rating');
        }
        return $this->hasEshopAgeRatingColumn;
    }
}

