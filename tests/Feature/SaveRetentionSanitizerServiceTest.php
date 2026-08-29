<?php

namespace Tests\Feature;

use App\Models\Save;
use App\Models\User;
use App\Services\SaveRetentionSanitizerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaveRetentionSanitizerServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sanitizes_rows_even_when_title_id_in_db_has_spaces_or_lowercase(): void
    {
        $user = User::factory()->create([
            'save_sanitize_mode' => SaveRetentionSanitizerService::MODE_KEEP_LAST,
        ]);

        $canonicalTitleId = '0100ABCD0100ABCD';
        $dirtyTitleId = ' 0100abcd0100abcd ';

        $oldest = Save::create([
            'user_id' => $user->id,
            'title_id' => $dirtyTitleId,
            'game_name' => 'Dirty Save 1',
            'slot_name' => 'A',
            'size_bytes' => 1,
            'sha256' => hash('sha256', 'a'),
            'path' => '',
            'created_at' => now()->subMinutes(3),
            'updated_at' => now()->subMinutes(3),
        ]);

        Save::create([
            'user_id' => $user->id,
            'title_id' => $dirtyTitleId,
            'game_name' => 'Dirty Save 2',
            'slot_name' => 'B',
            'size_bytes' => 1,
            'sha256' => hash('sha256', 'b'),
            'path' => '',
            'created_at' => now()->subMinutes(2),
            'updated_at' => now()->subMinutes(2),
        ]);

        $latest = Save::create([
            'user_id' => $user->id,
            'title_id' => $dirtyTitleId,
            'game_name' => 'Dirty Save 3',
            'slot_name' => 'C',
            'size_bytes' => 1,
            'sha256' => hash('sha256', 'c'),
            'path' => '',
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);

        $result = app(SaveRetentionSanitizerService::class)->sanitizeForUserTitle($user, $canonicalTitleId);

        $this->assertSame(SaveRetentionSanitizerService::MODE_KEEP_LAST, $result['mode']);
        $this->assertSame(1, $result['keep']);
        $this->assertSame(3, $result['scanned']);
        $this->assertSame(2, $result['deleted']);
        $this->assertSame(0, $result['skipped']);

        $remainingIds = Save::query()->where('user_id', $user->id)->pluck('id')->all();
        $this->assertCount(1, $remainingIds);
        $this->assertContains($latest->id, $remainingIds);
        $this->assertNotContains($oldest->id, $remainingIds);
    }
}

