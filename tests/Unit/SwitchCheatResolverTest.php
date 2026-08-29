<?php

namespace Tests\Unit;

use App\Services\SwitchCheatResolver;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SwitchCheatResolverTest extends TestCase
{
    public function test_status_many_returns_map_for_multiple_titles(): void
    {
        config()->set('switch-cheats.local_contents_path', '');
        config()->set('switch-cheats.cache_minutes', 1);
        config()->set('switch-cheats.http_timeout', 5);
        config()->set('switch-cheats.versions_url', 'https://cheats.test/versions.json');

        Http::fake([
            'https://cheats.test/versions.json' => Http::response([
                '0100000000001000' => [
                    'title' => 'Game One',
                    'latest' => 2,
                    '1' => 'AAAAAAAAAAAAAAAA',
                    '2' => 'BBBBBBBBBBBBBBBB',
                ],
                '0100000000002000' => [
                    'title' => 'Game Two',
                    'latest' => 1,
                    '1' => 'CCCCCCCCCCCCCCCC',
                ],
            ]),
        ]);

        $resolver = app(SwitchCheatResolver::class);
        $result = $resolver->statusMany([
            '0100000000001000',
            '0100000000002000',
            '0100000000003000',
        ]);

        $this->assertTrue($result['0100000000001000']['ok']);
        $this->assertSame('BBBBBBBBBBBBBBBB', $result['0100000000001000']['latest_build_id']);
        $this->assertSame(['BBBBBBBBBBBBBBBB', 'AAAAAAAAAAAAAAAA'], $result['0100000000001000']['available_build_ids']);

        $this->assertTrue($result['0100000000002000']['ok']);
        $this->assertSame(['CCCCCCCCCCCCCCCC'], $result['0100000000002000']['available_build_ids']);

        $this->assertFalse($result['0100000000003000']['ok']);
        $this->assertSame('no_cheats_found', $result['0100000000003000']['error']);

        Http::assertSentCount(1);
    }

    public function test_status_from_base_preserves_exact_and_all_modes(): void
    {
        $resolver = app(SwitchCheatResolver::class);
        $base = [
            'ok' => true,
            'title_id' => '0100000000001000',
            'title' => 'Game One',
            'available_build_ids' => ['BBBBBBBBBBBBBBBB', 'AAAAAAAAAAAAAAAA'],
            'latest_build_id' => 'BBBBBBBBBBBBBBBB',
        ];

        $exact = $resolver->statusFromBase($base, 'AAAAAAAAAAAAAAAA', true);
        $this->assertSame('exact', $exact['match_type']);
        $this->assertSame('AAAAAAAAAAAAAAAA', $exact['selected_build_id']);

        $all = $resolver->statusFromBase($base, null, true);
        $this->assertSame('all', $all['match_type']);
        $this->assertNull($all['selected_build_id']);

        $latest = $resolver->statusFromBase($base, null, false);
        $this->assertSame('latest', $latest['match_type']);
        $this->assertSame('BBBBBBBBBBBBBBBB', $latest['selected_build_id']);
    }
}

