<?php

namespace App\Services\Saves;

use App\Models\Save;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Constrói os contextos de avaliação (por jogo e de plataforma) a partir das
 * linhas de {@see Save} e os roda contra o {@see SaveAchievementEvaluator}.
 *
 * É a ponte entre o banco e o motor puro de conquistas, consumida pela tela de
 * save do jogo, pelo hub de perfil e pelos selos dos cards.
 */
class SaveAchievementAggregator
{
    public function __construct(private SaveAchievementEvaluator $evaluator)
    {
    }

    /**
     * Monta o contexto de um título a partir das suas linhas de save.
     *
     * @param iterable<int,Save|object> $rows
     * @return array<string,mixed>
     */
    public function gameContext(iterable $rows): array
    {
        $rows = $rows instanceof Collection ? $rows : collect($rows);

        $slots = [];
        $profiles = [];
        $cloud = false;
        $edizonMatch = false;
        $edizonFields = 0;
        $progress = null;
        $titleId = '';
        $fields = [];

        foreach ($rows as $row) {
            if ($titleId === '') {
                $titleId = strtoupper(trim((string) ($row->title_id ?? '')));
            }

            $slot = trim((string) ($row->slot_name ?? ''));
            $slots[$slot !== '' ? $slot : 'unknown'] = true;

            foreach ($this->toArray($row->parsed_profiles ?? null) as $profile) {
                $profile = trim((string) $profile);
                if ($profile !== '') {
                    $profiles[$profile] = true;
                }
            }

            if (!empty($row->gdrive_file_id)) {
                $cloud = true;
            }

            if ($row->progress_percent !== null) {
                $progress = max((int) $progress, (int) $row->progress_percent);
            }

            $stats = $this->toArray($row->parsed_stats ?? null);
            $edizon = isset($stats['edizon']) && is_array($stats['edizon']) ? $stats['edizon'] : [];
            if (!empty($edizon['match'])) {
                $edizonMatch = true;
            }
            $edizonFieldList = is_array($edizon['fields'] ?? null) ? $edizon['fields'] : [];
            $edizonFields = max($edizonFields, count($edizonFieldList));

            // Mapa label(min) → maior valor numérico, p/ conquistas curadas.
            foreach ($edizonFieldList as $f) {
                if (!is_array($f)) {
                    continue;
                }
                $label = strtolower(trim((string) ($f['label'] ?? '')));
                if ($label === '') {
                    continue;
                }
                $num = $this->parseNumeric((string) ($f['display_value'] ?? $f['value'] ?? ''));
                if ($num === null) {
                    continue;
                }
                $fields[$label] = isset($fields[$label]) ? max($fields[$label], $num) : $num;
            }
        }

        return [
            'title_id' => $titleId,
            'progress_percent' => $progress,
            'slots_count' => count($slots),
            'profiles_count' => count($profiles),
            'cloud' => $cloud,
            'edizon_match' => $edizonMatch,
            'edizon_fields_count' => $edizonFields,
            'fields' => $fields,
            'save_count' => $rows->count(),
        ];
    }

    /**
     * Extrai um número de um valor de campo (ex.: "9,999" → 9999.0).
     */
    private function parseNumeric(string $raw): ?float
    {
        $digits = preg_replace('/[^0-9]/', '', $raw);
        if ($digits === '' || $digits === null) {
            return null;
        }

        return (float) $digits;
    }

    /**
     * Avalia as conquistas de um título a partir das suas linhas.
     *
     * @param iterable<int,Save|object> $rows
     * @return array<string,mixed>
     */
    public function forTitle(iterable $rows): array
    {
        $context = $this->gameContext($rows);

        return [
            'context' => $context,
            'achievements' => $this->evaluator->evaluateGame($context),
        ];
    }

    /**
     * Rollup completo de um usuário: conquistas por título, de plataforma,
     * marcos recentes e totais para o hub de perfil.
     *
     * @return array<string,mixed>
     */
    public function forUser(int $userId): array
    {
        $rows = Save::query()
            ->where('user_id', $userId)
            ->get();

        return $this->buildRollup($rows);
    }

    /**
     * @param Collection<int,Save|object> $rows
     * @return array<string,mixed>
     */
    public function buildRollup(Collection $rows): array
    {
        $byTitle = $rows->groupBy(fn ($row) => strtoupper(trim((string) ($row->title_id ?? ''))));

        $titles = [];
        $recent = [];
        $totalEarned = 0;

        $platformContext = [
            'titles_count' => 0,
            'tracked_titles_count' => 0,
            'edizon_titles_count' => 0,
            'files_count' => $rows->count(),
            'cloud_titles_count' => 0,
            'total_size_bytes' => (int) $rows->sum(fn ($row) => (int) ($row->size_bytes ?? 0)),
        ];

        foreach ($byTitle as $titleId => $titleRows) {
            if ($titleId === '') {
                continue;
            }

            $context = $this->gameContext($titleRows);
            $achievements = $this->evaluator->evaluateGame($context);

            $platformContext['titles_count']++;
            if ($context['progress_percent'] !== null) {
                $platformContext['tracked_titles_count']++;
            }
            if ($context['edizon_match']) {
                $platformContext['edizon_titles_count']++;
            }
            if ($context['cloud']) {
                $platformContext['cloud_titles_count']++;
            }

            $lastSyncedAt = $this->latestTimestamp($titleRows);
            $gameName = $this->resolveGameName($titleRows, $titleId);
            $totalEarned += $achievements['earned_count'];

            $titles[$titleId] = [
                'title_id' => $titleId,
                'game_name' => $gameName,
                'progress_percent' => $context['progress_percent'],
                'last_synced_at' => $lastSyncedAt,
                'achievements' => $achievements,
            ];

            foreach ($achievements['earned'] as $earned) {
                $recent[] = $earned + [
                    'title_id' => $titleId,
                    'game_name' => $gameName,
                    'earned_at' => $lastSyncedAt,
                ];
            }
        }

        // Ordena títulos por sincronização mais recente para a vitrine.
        uasort($titles, fn ($a, $b) => ($b['last_synced_at']?->getTimestamp() ?? 0) <=> ($a['last_synced_at']?->getTimestamp() ?? 0));

        usort($recent, fn ($a, $b) => ($b['earned_at']?->getTimestamp() ?? 0) <=> ($a['earned_at']?->getTimestamp() ?? 0));

        $platform = $this->evaluator->evaluatePlatform($platformContext);

        return [
            'titles' => $titles,
            'platform' => $platform,
            'recent' => array_slice($recent, 0, 12),
            'totals' => [
                'titles_count' => $platformContext['titles_count'],
                'tracked_titles_count' => $platformContext['tracked_titles_count'],
                'game_achievements_earned' => $totalEarned,
                'platform_achievements_earned' => $platform['earned_count'],
                'total_size_bytes' => $platformContext['total_size_bytes'],
            ],
        ];
    }

    /**
     * @param iterable<int,mixed>|string|null $value
     * @return array<int,mixed>
     */
    private function toArray($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if ($value instanceof Collection) {
            return $value->all();
        }
        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private function latestTimestamp(Collection $rows): ?Carbon
    {
        $latest = null;
        foreach ($rows as $row) {
            $stamp = $row->save_timestamp ?? $row->updated_at ?? $row->created_at ?? null;
            if ($stamp === null) {
                continue;
            }
            $carbon = $stamp instanceof Carbon ? $stamp : Carbon::parse((string) $stamp);
            if ($latest === null || $carbon->greaterThan($latest)) {
                $latest = $carbon;
            }
        }

        return $latest;
    }

    private function resolveGameName(Collection $rows, string $titleId): string
    {
        foreach ($rows as $row) {
            $name = trim((string) ($row->game_name ?? ''));
            if ($name !== '') {
                return $name;
            }
        }

        return $titleId;
    }
}
