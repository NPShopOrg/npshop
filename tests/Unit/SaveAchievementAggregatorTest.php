<?php

namespace Tests\Unit;

use App\Services\Saves\SaveAchievementAggregator;
use App\Services\Saves\SaveAchievementEvaluator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class SaveAchievementAggregatorTest extends TestCase
{
    private function aggregator(): SaveAchievementAggregator
    {
        return new SaveAchievementAggregator(new SaveAchievementEvaluator());
    }

    private function row(array $attrs): object
    {
        return (object) array_merge([
            'title_id' => '0100000000000001',
            'game_name' => 'Demo Game',
            'slot_name' => 'slot1',
            'parsed_profiles' => [],
            'parsed_stats' => [],
            'gdrive_file_id' => null,
            'progress_percent' => null,
            'size_bytes' => 0,
            'save_timestamp' => '2026-06-01 10:00:00',
            'updated_at' => '2026-06-01 10:00:00',
            'created_at' => '2026-06-01 10:00:00',
        ], $attrs);
    }

    public function test_game_context_aggregates_signals_across_rows(): void
    {
        $rows = new Collection([
            $this->row(['slot_name' => 'A', 'progress_percent' => 30, 'gdrive_file_id' => null]),
            $this->row([
                'slot_name' => 'B',
                'progress_percent' => 80,
                'gdrive_file_id' => 'gd-123',
                'parsed_profiles' => ['Player1'],
                'parsed_stats' => ['edizon' => ['match' => true, 'fields' => [1, 2, 3, 4, 5, 6]]],
            ]),
        ]);

        $ctx = $this->aggregator()->gameContext($rows);

        $this->assertSame(80, $ctx['progress_percent']); // máximo
        $this->assertSame(2, $ctx['slots_count']);
        $this->assertSame(1, $ctx['profiles_count']);
        $this->assertTrue($ctx['cloud']);
        $this->assertTrue($ctx['edizon_match']);
        $this->assertSame(6, $ctx['edizon_fields_count']);
        $this->assertSame(2, $ctx['save_count']);
    }

    public function test_game_context_extracts_title_and_numeric_fields(): void
    {
        $rows = new Collection([
            $this->row([
                'title_id' => '0100152000022000',
                'parsed_stats' => ['edizon' => ['match' => true, 'fields' => [
                    ['label' => 'Coins', 'value' => '1,234'],
                    ['label' => 'Drifts', 'value' => '5000'],
                ]]],
            ]),
        ]);

        $ctx = $this->aggregator()->gameContext($rows);

        $this->assertSame('0100152000022000', $ctx['title_id']);
        $this->assertSame(1234.0, $ctx['fields']['coins']);
        $this->assertSame(5000.0, $ctx['fields']['drifts']);
    }

    public function test_for_title_returns_evaluated_achievements(): void
    {
        $rows = new Collection([$this->row(['progress_percent' => 100, 'gdrive_file_id' => 'x'])]);

        $result = $this->aggregator()->forTitle($rows);

        $earned = array_map(fn ($a) => $a['id'], $result['achievements']['earned']);
        $this->assertContains('completion_100', $earned);
        $this->assertContains('cloud_safe', $earned);
    }

    public function test_build_rollup_produces_platform_and_recent(): void
    {
        $rows = new Collection([
            $this->row(['title_id' => 'AAAA000000000001', 'game_name' => 'Alpha', 'progress_percent' => 100, 'size_bytes' => 30 * 1073741824, 'save_timestamp' => '2026-06-10 09:00:00']),
            $this->row(['title_id' => 'BBBB000000000002', 'game_name' => 'Beta', 'progress_percent' => 50, 'size_bytes' => 30 * 1073741824, 'save_timestamp' => '2026-06-20 09:00:00']),
        ]);

        $rollup = $this->aggregator()->buildRollup($rows);

        $this->assertSame(2, $rollup['totals']['titles_count']);
        $this->assertSame(2, $rollup['totals']['tracked_titles_count']);

        // Plataforma: 2 títulos não bate collector_5; 60GB bate archivist.
        $platformEarned = array_map(fn ($a) => $a['id'], $rollup['platform']['earned']);
        $this->assertContains('archivist_50gb', $platformEarned);
        $this->assertNotContains('collector_5', $platformEarned);

        // Vitrine ordenada por sync mais recente (Beta antes de Alpha).
        $this->assertSame('BBBB000000000002', array_key_first($rollup['titles']));

        // Feed "recente" não vazio e carrega o nome do jogo.
        $this->assertNotEmpty($rollup['recent']);
        $this->assertArrayHasKey('game_name', $rollup['recent'][0]);
    }
}
