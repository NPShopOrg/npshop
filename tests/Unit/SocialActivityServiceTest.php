<?php

namespace Tests\Unit;

use App\Services\Social\SocialActivityService;
use PHPUnit\Framework\TestCase;

class SocialActivityServiceTest extends TestCase
{
    private function service(): SocialActivityService
    {
        return new SocialActivityService();
    }

    public function test_rank_and_slice_orders_by_recency_and_limits(): void
    {
        $svc = $this->service();
        $events = [
            ['type' => 'a', 'ts' => 100],
            ['type' => 'b', 'ts' => 300],
            ['type' => 'c', 'ts' => 200],
        ];

        $out = $svc->rankAndSlice($events, 2);

        $this->assertCount(2, $out);
        $this->assertSame('b', $out[0]['type']); // mais recente
        $this->assertSame('c', $out[1]['type']);
    }

    public function test_rank_and_slice_handles_missing_ts(): void
    {
        $svc = $this->service();
        $out = $svc->rankAndSlice([['type' => 'x'], ['type' => 'y', 'ts' => 5]], 10);

        $this->assertSame('y', $out[0]['type']);
        $this->assertCount(2, $out);
    }

    public function test_headline_prefers_completion_100_then_tier(): void
    {
        $svc = $this->service();

        $earned = [
            ['id' => 'cloud_safe', 'tier' => 'bronze'],
            ['id' => 'completion_100', 'tier' => 'platinum'],
            ['id' => 'deep_read', 'tier' => 'gold'],
        ];
        $this->assertSame('completion_100', $svc->pickHeadlineAchievement($earned)['id']);
    }

    public function test_headline_uses_tier_when_no_completion_100(): void
    {
        $svc = $this->service();

        $earned = [
            ['id' => 'first_backup', 'tier' => 'bronze'],
            ['id' => 'deep_read', 'tier' => 'gold'],
            ['id' => 'multi_slot', 'tier' => 'silver'],
        ];
        $this->assertSame('deep_read', $svc->pickHeadlineAchievement($earned)['id']);
    }

    public function test_headline_null_when_empty(): void
    {
        $this->assertNull($this->service()->pickHeadlineAchievement([]));
    }
}
