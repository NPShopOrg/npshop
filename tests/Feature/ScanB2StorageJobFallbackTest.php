<?php

namespace Tests\Feature;

use App\Jobs\ScanB2StorageJob;
use App\Http\Controllers\AdminController;
use App\Models\Game;
use App\Models\GameData;
use App\Models\User;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class ScanB2StorageJobFallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_b2_uses_fallback_user_when_configured_target_is_missing(): void
    {
        $fallbackUser = User::factory()->create();
        $jobId = 'job-fallback-user-001';

        $provider = Mockery::mock(B2StorageProvider::class);
        $provider->shouldReceive('listFilesRecursive')
            ->once()
            ->with('')
            ->andReturn([]);
        $this->app->instance(B2StorageProvider::class, $provider);

        $job = new ScanB2StorageJob(
            jobId: $jobId,
            userId: 999999,
            requestedByUserId: $fallbackUser->id,
            mode: 'complete',
            strictMetadata: true,
            forceRescan: false
        );

        $job->handle();

        $state = Cache::get("npshop:job:{$jobId}");
        $this->assertIsArray($state);
        $this->assertSame('done', $state['status'] ?? null);
        $this->assertSame('Sincronizacao do B2 concluida!', $state['current'] ?? null);
        $this->assertSame($fallbackUser->id, (int) ($state['owner_id'] ?? 0));
    }

    public function test_only_new_uses_cached_titleid_index_without_scanning_existing_folders(): void
    {
        $user = User::factory()->create();
        $titleId = '0100AAAA00000000';
        $jobId = 'job-only-new-cache-001';

        Game::query()->create([
            'user_id' => $user->id,
            'titleid' => $titleId,
            'title' => 'Cached Game',
            'url' => "games/{$titleId}/base/Cached Game [{$titleId}][v0].nsz",
            'filename' => "Cached Game [{$titleId}][v0].nsz",
            'fileSize' => 123,
            'console' => 'switch',
            'storage_provider' => 'b2',
            'shared' => 1,
            'status' => 'active',
        ]);

        Cache::put(
            'scan:b2:titleid-folders:v2:games:depth:3',
            [$titleId => ["games/{$titleId}"]],
            now()->addHour()
        );

        $provider = Mockery::mock(B2StorageProvider::class);
        $provider->shouldNotReceive('listFolders');
        $provider->shouldNotReceive('listFilesRecursive');
        $this->app->instance(B2StorageProvider::class, $provider);

        $job = new ScanB2StorageJob(
            jobId: $jobId,
            userId: $user->id,
            requestedByUserId: $user->id,
            mode: 'only_new',
            strictMetadata: true,
            forceRescan: false
        );

        $job->handle();

        $state = Cache::get("npshop:job:{$jobId}");
        $this->assertIsArray($state);
        $this->assertSame('done', $state['status'] ?? null);
        $this->assertSame(0, (int) ($state['processed'] ?? -1));
        $this->assertTrue(collect($state['logs'] ?? [])->contains(
            fn ($line) => str_contains((string) $line, 'sem varrer titleids existentes')
        ));
    }

    public function test_admin_b2_title_catalog_uses_gamedata_and_single_titleid_prefix_lookup(): void
    {
        $titleId = '0100BBBB00000000';
        $updateId = '0100BBBB00000800';
        Cache::forget('admin:b2:title-paths:v2:' . $titleId);

        GameData::query()->create([
            'titleid' => $titleId,
            'name' => 'GameData Title',
            'image' => "site/images/{$titleId}.jpg",
        ]);

        $provider = Mockery::mock(B2StorageProvider::class);
        $provider->shouldReceive('listFilesRecursive')
            ->once()
            ->with("games/{$titleId}")
            ->andReturn([
                ['FullPath' => "games/{$titleId}/base/GameData Title [{$titleId}][v0].nsz"],
                ['FullPath' => "games/{$titleId}/updates/{$updateId}/GameData Title Update [{$updateId}][v65536].nsz"],
            ]);
        $provider->shouldReceive('generateCdnUrl')
            ->andReturnUsing(fn (string $path) => 'https://cdn.test/' . ltrim($path, '/'));
        $this->app->instance(B2StorageProvider::class, $provider);

        $controller = $this->app->make(AdminController::class);
        $method = new \ReflectionMethod($controller, 'buildB2TitleCatalogByTitleId');
        $method->setAccessible(true);

        $catalog = $method->invoke($controller, $titleId, false);

        $this->assertIsArray($catalog);
        $this->assertSame($titleId, $catalog['game']['titleid'] ?? null);
        $this->assertSame('GameData Title', $catalog['game']['title'] ?? null);
        $this->assertSame("games/{$titleId}/base/GameData Title [{$titleId}][v0].nsz", $catalog['game']['path'] ?? null);
        $this->assertSame(1, $catalog['counts']['updates'] ?? null);
        $this->assertSame($updateId, $catalog['updates'][0]['program_id'] ?? null);
    }
}
