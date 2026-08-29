<?php

namespace App\Services\Saves;

/**
 * Catálogo declarativo de conquistas derivadas dos saves.
 *
 * O Switch não expõe achievements nativos, então toda conquista é sintetizada
 * a partir do que o pipeline de saves já lê: progresso (progress_percent),
 * leitura profunda via EdiZon (campos), engajamento (slots/perfis/cloud) e
 * agregados de coleção no nível da plataforma.
 *
 * Cada definição é pura (closures sobre um array de contexto), sem Eloquent,
 * para ser trivialmente testável e reutilizável pelas três superfícies
 * (tela do jogo, hub de perfil e selos nos cards).
 *
 * Contexto de jogo esperado (todas as chaves opcionais, com defaults seguros):
 *   - progress_percent      ?int   maior progresso conhecido do título (0-100)
 *   - slots_count           int    nº de slots distintos
 *   - profiles_count        int    nº de perfis/contas detectados
 *   - cloud                 bool   ao menos um save na nuvem
 *   - edizon_match          bool   houve match de config EdiZon
 *   - edizon_fields_count   int    nº de campos lidos via EdiZon
 *   - save_count            int    nº de saves do título
 *
 * Contexto de plataforma:
 *   - titles_count          int    títulos com saves
 *   - tracked_titles_count  int    títulos com leitura de progresso
 *   - edizon_titles_count   int    títulos com leitura profunda
 *   - files_count           int    total de arquivos de save
 *   - cloud_titles_count    int    títulos com save na nuvem
 *   - total_size_bytes      int    soma de bytes guardados
 */
class SaveAchievementCatalog
{
    private const GB = 1073741824;

    /**
     * Conquistas avaliadas por título.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function gameAchievements(): array
    {
        return [
            // Trilha de conclusão — sinal universal e confiável (progress_percent).
            self::completionTier('completion_25', 'Primeiros passos', 'Chegou a 25% de progresso.', 'bronze', 25),
            self::completionTier('completion_50', 'Meio caminho', 'Alcançou 50% de progresso.', 'silver', 50),
            self::completionTier('completion_75', 'Reta final', 'Passou de 75% de progresso.', 'gold', 75),
            self::completionTier('completion_100', 'Zerado', 'Completou 100% do que o save registra.', 'platinum', 100),

            // Engajamento de backup.
            [
                'id' => 'first_backup',
                'group' => 'engagement',
                'title' => 'Primeiro backup',
                'description' => 'Guardou o primeiro save deste jogo.',
                'icon' => 'bi-cloud-arrow-up-fill',
                'tier' => 'bronze',
                'check' => fn (array $c) => (int) ($c['save_count'] ?? 0) >= 1,
            ],
            [
                'id' => 'cloud_safe',
                'group' => 'engagement',
                'title' => 'A salvo na nuvem',
                'description' => 'Tem ao menos um save sincronizado na nuvem.',
                'icon' => 'bi-cloud-check-fill',
                'tier' => 'bronze',
                'check' => fn (array $c) => (bool) ($c['cloud'] ?? false),
            ],
            [
                'id' => 'multi_slot',
                'group' => 'engagement',
                'title' => 'Mais de um caminho',
                'description' => 'Mantém 2 ou mais slots distintos.',
                'icon' => 'bi-layers-fill',
                'tier' => 'silver',
                'check' => fn (array $c) => (int) ($c['slots_count'] ?? 0) >= 2,
                'progress' => fn (array $c) => [(int) ($c['slots_count'] ?? 0), 2],
            ],

            // Leitura profunda (EdiZon).
            [
                'id' => 'deep_read',
                'group' => 'reading',
                'title' => 'Save decifrado',
                'description' => 'A plataforma leu 5+ campos internos deste save.',
                'icon' => 'bi-binoculars-fill',
                'tier' => 'gold',
                'check' => fn (array $c) => (bool) ($c['edizon_match'] ?? false)
                    && (int) ($c['edizon_fields_count'] ?? 0) >= 5,
                'progress' => fn (array $c) => [(int) ($c['edizon_fields_count'] ?? 0), 5],
            ],
        ];
    }

    /**
     * Conquistas de coleção/uso no nível da plataforma (cross-game).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function platformAchievements(): array
    {
        return [
            self::collectionTier('collector_5', 'Colecionador', 'Guardou saves de 5 jogos.', 'bronze', 5),
            self::collectionTier('collector_25', 'Acervo respeitável', 'Guardou saves de 25 jogos.', 'silver', 25),
            self::collectionTier('collector_100', 'Biblioteca viva', 'Guardou saves de 100 jogos.', 'platinum', 100),
            [
                'id' => 'tracked_10',
                'group' => 'collection',
                'title' => 'Sob controle',
                'description' => '10 jogos com leitura de progresso.',
                'icon' => 'bi-graph-up-arrow',
                'tier' => 'silver',
                'check' => fn (array $c) => (int) ($c['tracked_titles_count'] ?? 0) >= 10,
                'progress' => fn (array $c) => [(int) ($c['tracked_titles_count'] ?? 0), 10],
            ],
            [
                'id' => 'reader_10',
                'group' => 'reading',
                'title' => 'Leitor de saves',
                'description' => '10 jogos com leitura profunda dos dados.',
                'icon' => 'bi-journal-richtext',
                'tier' => 'gold',
                'check' => fn (array $c) => (int) ($c['edizon_titles_count'] ?? 0) >= 10,
                'progress' => fn (array $c) => [(int) ($c['edizon_titles_count'] ?? 0), 10],
            ],
            [
                'id' => 'archivist_50gb',
                'group' => 'collection',
                'title' => 'Arquivista',
                'description' => 'Acumulou 50 GB de saves guardados.',
                'icon' => 'bi-hdd-stack-fill',
                'tier' => 'gold',
                'check' => fn (array $c) => (int) ($c['total_size_bytes'] ?? 0) >= 50 * self::GB,
                'progress' => fn (array $c) => [
                    (int) round(((int) ($c['total_size_bytes'] ?? 0)) / self::GB),
                    50,
                ],
            ],
        ];
    }

    /**
     * Conquistas curadas por título, mapeadas a campos lidos via EdiZon.
     * As chaves de campo são o label em minúsculas (ver SaveAchievementAggregator).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function curatedFor(string $titleId): array
    {
        return self::curated()[strtoupper(trim($titleId))] ?? [];
    }

    /**
     * @return array<string,array<int,array<string,mixed>>>
     */
    private static function curated(): array
    {
        return [
            // Mario Kart 8 Deluxe — campos: coins, race rating, battle rating, drifts, mini-turbos.
            '0100152000022000' => [
                self::fieldTier('mk8_coins_1000', 'Garagem recheada', '1000+ moedas acumuladas em Mario Kart 8.', 'silver', 'coins', 1000, 'bi-coin'),
                self::fieldTier('mk8_coins_5000', 'Tesouro sobre rodas', '5000+ moedas acumuladas em Mario Kart 8.', 'gold', 'coins', 5000, 'bi-coin'),
            ],
            // Super Smash Bros. Ultimate — campos: gold, spirit points (sp), skill points, tickets, hammers.
            '01006A800016E000' => [
                self::fieldTier('smash_gold_50k', 'Cofre cheio', '50.000+ de Gold em Smash Ultimate.', 'silver', 'gold', 50000, 'bi-coin'),
                self::fieldTier('smash_gold_200k', 'Magnata', '200.000+ de Gold em Smash Ultimate.', 'gold', 'gold', 200000, 'bi-gem'),
            ],
            // Donkey Kong Country: Tropical Freeze — campos: banana coins, balões, squawks.
            '0100C1F0051B6000' => [
                self::fieldTier('dk_bananas_1000', 'Mestre das bananas', '1000+ Banana Coins em Tropical Freeze.', 'silver', 'banana coins', 1000, 'bi-coin'),
            ],
            // Yoshi's Crafted World — campo: coins.
            '01006000040C2000' => [
                self::fieldTier('yoshi_coins_1000', 'Artesão econômico', '1000+ moedas em Yoshi\'s Crafted World.', 'silver', 'coins', 1000, 'bi-coin'),
            ],
        ];
    }

    private static function fieldTier(string $id, string $title, string $description, string $tier, string $field, float $target, string $icon): array
    {
        return [
            'id' => $id,
            'group' => 'mastery',
            'title' => $title,
            'description' => $description,
            'icon' => $icon,
            'tier' => $tier,
            'check' => fn (array $c) => (float) (($c['fields'][$field] ?? 0)) >= $target,
            'progress' => fn (array $c) => [(int) round((float) ($c['fields'][$field] ?? 0)), (int) $target],
        ];
    }

    private static function completionTier(string $id, string $title, string $description, string $tier, int $target): array
    {
        return [
            'id' => $id,
            'group' => 'completion',
            'title' => $title,
            'description' => $description,
            'icon' => 'bi-trophy-fill',
            'tier' => $tier,
            'check' => fn (array $c) => ($c['progress_percent'] ?? null) !== null
                && (int) $c['progress_percent'] >= $target,
            'progress' => fn (array $c) => [(int) ($c['progress_percent'] ?? 0), $target],
        ];
    }

    private static function collectionTier(string $id, string $title, string $description, string $tier, int $target): array
    {
        return [
            'id' => $id,
            'group' => 'collection',
            'title' => $title,
            'description' => $description,
            'icon' => 'bi-collection-fill',
            'tier' => $tier,
            'check' => fn (array $c) => (int) ($c['titles_count'] ?? 0) >= $target,
            'progress' => fn (array $c) => [(int) ($c['titles_count'] ?? 0), $target],
        ];
    }
}
