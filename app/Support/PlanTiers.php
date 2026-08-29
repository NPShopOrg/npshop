<?php

namespace App\Support;

/**
 * Ranking de planos NPShop derivado de config/npshop_products.php (ordem ascendente
 * de annual_plans). Usado para gates "plano X ou superior" (ex.: NPGuard = Mario+).
 * Não há coluna de rank; a ordem do array É o rank.
 */
class PlanTiers
{
    /** Ordem canônica dos tiers (ascending): toad < yoshi < luigi < mario < fire_mario < galaxy < rainbow_star */
    public static function order(): array
    {
        return array_map('strval', array_keys((array) config('npshop_products.annual_plans', [])));
    }

    /** Rank do código do plano (>=0). -1 se desconhecido/vazio. */
    public static function rank(?string $code): int
    {
        $code = strtolower(trim((string) $code));
        if ($code === '') {
            return -1;
        }
        $idx = array_search($code, self::order(), true);
        return $idx === false ? -1 : (int) $idx;
    }

    /** True se $code >= $min na hierarquia de planos. */
    public static function isAtLeast(?string $code, string $min): bool
    {
        $r = self::rank($code);
        return $r >= 0 && $r >= self::rank($min);
    }

    /**
     * Melhor rank entre os vários campos de plano de um usuário
     * (subscription_plan_code mensal, premium_grant_plan_code, plan).
     */
    public static function bestRankFor(object $user): int
    {
        $best = -1;
        foreach (['subscription_plan_code', 'premium_grant_plan_code', 'plan'] as $field) {
            $best = max($best, self::rank($user->{$field} ?? null));
        }
        return $best;
    }
}
