<?php

namespace App\Services;

class GamerProgressService
{
    private const XP_PER_LEVEL = 250;

    private const RANKS = [
        'Rookie',
        'Bronze',
        'Silver',
        'Gold',
        'Platinum',
        'Diamond',
        'Master',
        'Legend',
    ];

    private const XP_WEIGHTS = [
        'games' => 20,
        'saves' => 12,
        'shared' => 15,
        'consoles' => 25,
        'badges' => 35,
    ];

    public function build(array $metrics): array
    {
        $games = max(0, (int) ($metrics['games'] ?? 0));
        $saves = max(0, (int) ($metrics['saves'] ?? 0));
        $shared = max(0, (int) ($metrics['shared'] ?? 0));
        $consoles = max(0, (int) ($metrics['consoles'] ?? 0));
        $badges = max(0, (int) ($metrics['badges'] ?? 0));

        $xpTotal = ($games * self::XP_WEIGHTS['games'])
            + ($saves * self::XP_WEIGHTS['saves'])
            + ($shared * self::XP_WEIGHTS['shared'])
            + ($consoles * self::XP_WEIGHTS['consoles'])
            + ($badges * self::XP_WEIGHTS['badges']);

        $level = max(1, (int) floor($xpTotal / self::XP_PER_LEVEL) + 1);
        $xpCurrent = $xpTotal % self::XP_PER_LEVEL;
        $xpPercent = (int) round(($xpCurrent / self::XP_PER_LEVEL) * 100);
        $rankIndex = min(count(self::RANKS) - 1, (int) floor(($level - 1) / 3));

        return [
            'xp_total' => $xpTotal,
            'xp_per_level' => self::XP_PER_LEVEL,
            'xp_current' => $xpCurrent,
            'xp_percent' => $xpPercent,
            'level' => $level,
            'rank_name' => self::RANKS[$rankIndex],
            'achievement_tracks' => [
                [
                    'label' => __('Coleção de Jogos'),
                    'value' => $games,
                    'goal' => 50,
                    'icon' => 'package',
                    'percent' => min(100, (int) round(($games / 50) * 100)),
                ],
                [
                    'label' => __('Mestre dos Saves'),
                    'value' => $saves,
                    'goal' => 100,
                    'icon' => 'save',
                    'percent' => min(100, (int) round(($saves / 100) * 100)),
                ],
                [
                    'label' => __('Caçador de Badges'),
                    'value' => $badges,
                    'goal' => 20,
                    'icon' => 'award',
                    'percent' => min(100, (int) round(($badges / 20) * 100)),
                ],
                [
                    'label' => __('Compartilhamento'),
                    'value' => $shared,
                    'goal' => 30,
                    'icon' => 'share-2',
                    'percent' => min(100, (int) round(($shared / 30) * 100)),
                ],
            ],
        ];
    }
}
