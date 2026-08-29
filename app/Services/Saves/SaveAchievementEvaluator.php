<?php

namespace App\Services\Saves;

/**
 * Avalia conquistas a partir de um contexto (jogo ou plataforma) contra o
 * {@see SaveAchievementCatalog}. Puro e sem efeitos colaterais.
 */
class SaveAchievementEvaluator
{
    /**
     * Avalia as conquistas de um título.
     *
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    public function evaluateGame(array $context): array
    {
        $defs = SaveAchievementCatalog::gameAchievements();

        // Conquistas curadas específicas do título (mapeadas a campos EdiZon).
        $titleId = (string) ($context['title_id'] ?? '');
        if ($titleId !== '') {
            $defs = array_merge($defs, SaveAchievementCatalog::curatedFor($titleId));
        }

        return $this->evaluate($defs, $context, 'game');
    }

    /**
     * Avalia as conquistas de plataforma (cross-game).
     *
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    public function evaluatePlatform(array $context): array
    {
        return $this->evaluate(SaveAchievementCatalog::platformAchievements(), $context, 'platform');
    }

    /**
     * @param array<int,array<string,mixed>> $definitions
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    public function evaluate(array $definitions, array $context, string $scope = 'game'): array
    {
        $list = [];
        $earnedCount = 0;

        foreach ($definitions as $definition) {
            $check = $definition['check'] ?? null;
            $earned = is_callable($check) ? (bool) $check($context) : false;
            if ($earned) {
                $earnedCount++;
            }

            $list[] = [
                'id' => (string) ($definition['id'] ?? ''),
                'scope' => $scope,
                'group' => (string) ($definition['group'] ?? 'misc'),
                'title' => (string) ($definition['title'] ?? ''),
                'description' => (string) ($definition['description'] ?? ''),
                'icon' => (string) ($definition['icon'] ?? 'bi-award-fill'),
                'tier' => (string) ($definition['tier'] ?? 'bronze'),
                'earned' => $earned,
                'progress' => $this->resolveProgress($definition, $context, $earned),
            ];
        }

        $total = count($list);

        return [
            'list' => $list,
            'earned' => array_values(array_filter($list, fn ($a) => $a['earned'])),
            'locked' => array_values(array_filter($list, fn ($a) => !$a['earned'])),
            'earned_count' => $earnedCount,
            'total_count' => $total,
            'percent' => $total > 0 ? (int) round(($earnedCount / $total) * 100) : 0,
        ];
    }

    /**
     * Normaliza a barra de progresso parcial de uma conquista (quando definida).
     *
     * @param array<string,mixed> $definition
     * @param array<string,mixed> $context
     * @return array<string,int>|null
     */
    private function resolveProgress(array $definition, array $context, bool $earned): ?array
    {
        $resolver = $definition['progress'] ?? null;
        if (!is_callable($resolver)) {
            return null;
        }

        $raw = $resolver($context);
        if (!is_array($raw) || count($raw) < 2) {
            return null;
        }

        $current = max(0, (int) $raw[0]);
        $target = max(1, (int) $raw[1]);
        $current = min($current, $target);

        return [
            'current' => $earned ? $target : $current,
            'target' => $target,
            'percent' => (int) round((min($current, $target) / $target) * 100),
        ];
    }
}
