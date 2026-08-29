<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DeviceAuth;
use App\Services\SwitchCheatResolver;
use App\Services\SwitchTranslationResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class HbContentStatusBatchPrefetchTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_status_uses_batch_prefetch_for_cheats_and_translations(): void
    {
        $user = User::factory()->create();

        $deviceAuth = Mockery::mock(DeviceAuth::class);
        $deviceAuth->shouldReceive('check')
            ->once()
            ->andReturn([
                'ok' => true,
                'user' => $user,
                'device_id' => 'DEVTEST1234',
            ]);
        $this->app->instance(DeviceAuth::class, $deviceAuth);

        $titleA = '0100000000001000';
        $titleB = '0100000000002000';

        $cheatBaseMap = [
            $titleA => [
                'ok' => true,
                'title_id' => $titleA,
                'title' => 'Game A',
                'available_build_ids' => ['BBBBBBBBBBBBBBBB', 'AAAAAAAAAAAAAAAA'],
                'latest_build_id' => 'BBBBBBBBBBBBBBBB',
            ],
            $titleB => [
                'ok' => true,
                'title_id' => $titleB,
                'title' => 'Game B',
                'available_build_ids' => ['CCCCCCCCCCCCCCCC'],
                'latest_build_id' => 'CCCCCCCCCCCCCCCC',
            ],
        ];

        $cheatResolver = Mockery::mock(SwitchCheatResolver::class);
        $cheatResolver->shouldReceive('statusMany')
            ->once()
            ->with(Mockery::on(function (array $ids) use ($titleA, $titleB) {
                sort($ids);
                return $ids === [$titleA, $titleB];
            }))
            ->andReturn($cheatBaseMap);
        $cheatResolver->shouldReceive('statusFromBase')
            ->times(2)
            ->andReturnUsing(function (array $base, ?string $buildId, bool $includeAll) {
                $available = $base['available_build_ids'] ?? [];
                $selected = ($buildId !== null && in_array($buildId, $available, true))
                    ? $buildId
                    : ($available[0] ?? null);

                return [
                    'ok' => true,
                    'title_id' => $base['title_id'] ?? null,
                    'title' => $base['title'] ?? null,
                    'requested_build_id' => $buildId,
                    'selected_build_id' => $includeAll ? null : $selected,
                    'latest_build_id' => $base['latest_build_id'] ?? null,
                    'match_type' => $includeAll ? 'all' : 'latest',
                    'available_build_ids' => $available,
                    'files' => [],
                ];
            });
        $this->app->instance(SwitchCheatResolver::class, $cheatResolver);

        $translationBaseMap = [
            $titleA => [
                'ok' => true,
                'title_id' => $titleA,
                'title' => 'Game A',
                'available_build_ids' => ['DDDDDDDDDDDDDDDD'],
                'has_buildless_translation' => false,
                'available_variants' => ['translation_only'],
                'has_dubbing_variant' => false,
            ],
            $titleB => [
                'ok' => false,
                'error' => 'no_translations_found',
                'title_id' => $titleB,
                'available_build_ids' => [],
                'has_buildless_translation' => false,
                'available_variants' => [],
                'has_dubbing_variant' => false,
            ],
        ];

        $translationResolver = Mockery::mock(SwitchTranslationResolver::class);
        $translationResolver->shouldReceive('statusMany')
            ->once()
            ->with(Mockery::on(function (array $ids) use ($titleA, $titleB) {
                sort($ids);
                return $ids === [$titleA, $titleB];
            }))
            ->andReturn($translationBaseMap);
        $translationResolver->shouldReceive('statusFromBase')
            ->times(2)
            ->andReturnUsing(function (array $base, ?string $buildId, bool $includeAll) {
                if (!($base['ok'] ?? false)) {
                    return [
                        'ok' => false,
                        'error' => $base['error'] ?? 'no_translations_found',
                        'title_id' => $base['title_id'] ?? null,
                        'available_build_ids' => [],
                    ];
                }

                return [
                    'ok' => true,
                    'title_id' => $base['title_id'] ?? null,
                    'title' => $base['title'] ?? null,
                    'requested_build_id' => $buildId ?? '',
                    'selected_build_id' => $includeAll ? '' : ($base['available_build_ids'][0] ?? ''),
                    'latest_build_id' => $base['available_build_ids'][0] ?? '',
                    'match_type' => $includeAll ? 'all' : 'latest',
                    'available_build_ids' => $base['available_build_ids'] ?? [],
                    'has_buildless_translation' => (bool) ($base['has_buildless_translation'] ?? false),
                    'available_variants' => $base['available_variants'] ?? [],
                    'has_dubbing_variant' => (bool) ($base['has_dubbing_variant'] ?? false),
                    'files' => [],
                ];
            });
        $this->app->instance(SwitchTranslationResolver::class, $translationResolver);

        $payload = [
            'response_mode' => 'processed',
            'titles' => [
                [
                    'title_id' => $titleA,
                    'active_build_id' => 'AAAAAAAAAAAAAAAA',
                    'local_build_ids' => ['AAAAAAAAAAAAAAAA'],
                    'active_translation_build_id' => 'DDDDDDDDDDDDDDDD',
                    'local_translation_build_ids' => [],
                    'local_translation_installed' => false,
                ],
                [
                    'title_id' => $titleB,
                    'active_build_id' => null,
                    'local_build_ids' => [],
                    'active_translation_build_id' => null,
                    'local_translation_build_ids' => [],
                    'local_translation_installed' => false,
                ],
            ],
        ];

        $response = $this->postJson('/api/hb/content/status', $payload, [
            'X-Device-ID' => 'DEVTEST1234',
            'X-App-Version' => '1.0.0',
        ]);

        $response->assertOk()
            ->assertJson([
                'ok' => true,
                'count' => 2,
            ])
            ->assertJsonPath('data.0.title_id', $titleA)
            ->assertJsonPath('data.0.cheats.has_cheats_available', true)
            ->assertJsonPath('data.0.translations.has_translations_available', true)
            ->assertJsonPath('data.1.title_id', $titleB)
            ->assertJsonPath('data.1.cheats.has_cheats_available', true)
            ->assertJsonPath('data.1.translations.has_translations_available', false);
    }
}

