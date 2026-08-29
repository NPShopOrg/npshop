<?php

namespace Tests\Unit;

use App\Services\Saves\SaveAchievementEvaluator;
use PHPUnit\Framework\TestCase;

class SaveAchievementEvaluatorTest extends TestCase
{
    private function ids(array $result, string $key): array
    {
        return array_map(fn ($a) => $a['id'], $result[$key]);
    }

    public function test_game_completion_tiers_unlock_by_progress(): void
    {
        $evaluator = new SaveAchievementEvaluator();

        $result = $evaluator->evaluateGame(['progress_percent' => 60, 'save_count' => 1]);

        $earned = $this->ids($result, 'earned');
        $this->assertContains('completion_25', $earned);
        $this->assertContains('completion_50', $earned);
        $this->assertNotContains('completion_75', $earned);
        $this->assertNotContains('completion_100', $earned);
        // first_backup também conta com save_count >= 1.
        $this->assertContains('first_backup', $earned);
    }

    public function test_game_progress_bar_is_clamped_and_completes_when_earned(): void
    {
        $evaluator = new SaveAchievementEvaluator();

        $list = collect_by_id($evaluator->evaluateGame(['progress_percent' => 40]));

        // Locked: barra reflete progresso parcial.
        $this->assertSame(['current' => 40, 'target' => 75, 'percent' => 53], $list['completion_75']['progress']);
        // Earned: barra cheia.
        $this->assertSame(['current' => 25, 'target' => 25, 'percent' => 100], $list['completion_25']['progress']);
    }

    public function test_game_with_no_signals_earns_nothing(): void
    {
        $evaluator = new SaveAchievementEvaluator();

        $result = $evaluator->evaluateGame([]);

        $this->assertSame(0, $result['earned_count']);
        $this->assertSame(0, $result['percent']);
        $this->assertGreaterThan(0, $result['total_count']);
    }

    public function test_deep_read_requires_match_and_enough_fields(): void
    {
        $evaluator = new SaveAchievementEvaluator();

        $without = collect_by_id($evaluator->evaluateGame(['edizon_match' => true, 'edizon_fields_count' => 3]));
        $this->assertFalse($without['deep_read']['earned']);

        $with = collect_by_id($evaluator->evaluateGame(['edizon_match' => true, 'edizon_fields_count' => 7]));
        $this->assertTrue($with['deep_read']['earned']);
    }

    public function test_platform_collection_and_archivist_tiers(): void
    {
        $evaluator = new SaveAchievementEvaluator();

        $result = $evaluator->evaluatePlatform([
            'titles_count' => 30,
            'tracked_titles_count' => 12,
            'edizon_titles_count' => 4,
            'total_size_bytes' => 60 * 1073741824,
        ]);

        $earned = $this->ids($result, 'earned');
        $this->assertContains('collector_5', $earned);
        $this->assertContains('collector_25', $earned);
        $this->assertNotContains('collector_100', $earned);
        $this->assertContains('tracked_10', $earned);
        $this->assertNotContains('reader_10', $earned); // 4 < 10
        $this->assertContains('archivist_50gb', $earned);
    }

    public function test_curated_achievements_merge_for_known_title(): void
    {
        $evaluator = new SaveAchievementEvaluator();

        $list = collect_by_id($evaluator->evaluateGame([
            'title_id' => '0100152000022000', // Mario Kart 8 Deluxe
            'progress_percent' => 50,
            'fields' => ['coins' => 1200.0],
        ]));

        $this->assertArrayHasKey('mk8_coins_1000', $list);
        $this->assertTrue($list['mk8_coins_1000']['earned']);
        $this->assertFalse($list['mk8_coins_5000']['earned']);
        // Barra parcial da curada bloqueada.
        $this->assertSame(['current' => 1200, 'target' => 5000, 'percent' => 24], $list['mk8_coins_5000']['progress']);
    }

    public function test_curated_absent_for_unknown_title(): void
    {
        $evaluator = new SaveAchievementEvaluator();

        $list = collect_by_id($evaluator->evaluateGame([
            'title_id' => 'FFFFFFFFFFFFFFFF',
            'progress_percent' => 30,
        ]));

        $this->assertArrayNotHasKey('mk8_coins_1000', $list);
        $this->assertArrayHasKey('completion_25', $list); // genéricas continuam
    }

    public function test_scope_is_tagged_on_each_achievement(): void
    {
        $evaluator = new SaveAchievementEvaluator();

        $game = $evaluator->evaluateGame(['progress_percent' => 100]);
        $platform = $evaluator->evaluatePlatform(['titles_count' => 5]);

        $this->assertSame('game', $game['list'][0]['scope']);
        $this->assertSame('platform', $platform['list'][0]['scope']);
    }
}

if (!function_exists('collect_by_id')) {
    function collect_by_id(array $result): array
    {
        $out = [];
        foreach ($result['list'] as $a) {
            $out[$a['id']] = $a;
        }

        return $out;
    }
}
