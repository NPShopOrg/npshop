<?php

namespace Tests\Feature;

use App\Models\Torrent;
use App\Services\Torrent\QbitClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTorrentArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_feed_excludes_archived_torrents_from_active_flow(): void
    {
        $this->withoutMiddleware();
        $this->mockQbitList();

        $active = $this->makeTorrent([
            'name' => 'Active Uploaded Torrent',
            'status' => Torrent::STATUS_UPLOADED,
            'progress' => 1,
            'download_progress' => 1,
            'upload_progress' => 1,
            'library_status' => Torrent::LIBRARY_STATUS_SYNCED,
        ]);

        $archived = $this->makeTorrent([
            'name' => 'Archived Uploaded Torrent',
            'status' => Torrent::STATUS_UPLOADED,
            'progress' => 1,
            'download_progress' => 1,
            'upload_progress' => 1,
            'library_status' => Torrent::LIBRARY_STATUS_SYNCED,
            'archived_at' => now(),
        ]);

        $this->getJson(route('admin.torrents.feed'))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $active->id)
            ->assertJsonPath('items.0.can_archive', true);

        $this->getJson(route('admin.torrents.feed', ['archived' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $archived->id)
            ->assertJsonPath('items.0.can_restore', true);
    }

    public function test_archive_completed_only_archives_active_uploaded_torrents(): void
    {
        $this->withoutMiddleware();

        $uploaded = $this->makeTorrent([
            'status' => Torrent::STATUS_UPLOADED,
            'progress' => 1,
            'download_progress' => 1,
            'upload_progress' => 1,
            'library_status' => Torrent::LIBRARY_STATUS_SYNCED,
        ]);
        $downloadCompleted = $this->makeTorrent([
            'status' => Torrent::STATUS_COMPLETED,
            'progress' => 1,
            'download_progress' => 1,
        ]);
        $failed = $this->makeTorrent([
            'status' => Torrent::STATUS_FAILED,
            'library_status' => Torrent::LIBRARY_STATUS_FAILED,
        ]);
        $alreadyArchivedAt = now()->subHour()->startOfMinute();
        $alreadyArchived = $this->makeTorrent([
            'status' => Torrent::STATUS_UPLOADED,
            'archived_at' => $alreadyArchivedAt,
        ]);

        $this->post(route('admin.torrents.archive-completed'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($uploaded->fresh()->archived_at);
        $this->assertNull($downloadCompleted->fresh()->archived_at);
        $this->assertNull($failed->fresh()->archived_at);
        $this->assertTrue($alreadyArchivedAt->equalTo($alreadyArchived->fresh()->archived_at));
    }

    public function test_feed_does_not_match_no_hash_torrent_to_qbit_item_owned_by_another_record(): void
    {
        $this->withoutMiddleware();

        $hash = 'd7aceb32b41dff2ff3c5fac5c477bc627849cddb';
        $this->makeTorrent([
            'name' => 'Dave the Diver [NSZ]',
            'hash' => $hash,
            'status' => Torrent::STATUS_UPLOADED,
            'progress' => 1,
            'download_progress' => 1,
            'upload_progress' => 1,
            'library_status' => Torrent::LIBRARY_STATUS_SYNCED,
        ]);
        $orphan = $this->makeTorrent([
            'name' => 'Dave the Diver [NSZ]',
            'hash' => null,
            'status' => Torrent::STATUS_COMPLETED,
            'progress' => 1,
            'download_progress' => 1,
            'upload_progress' => 0,
            'library_status' => Torrent::LIBRARY_STATUS_PENDING,
        ]);

        $this->mock(QbitClient::class, function ($mock) use ($hash): void {
            $mock->shouldReceive('listByCategory')->andReturn([[
                'hash' => $hash,
                'name' => 'Dave the Diver [NSZ]',
                'state' => 'pausedUP',
                'progress' => 1,
                'downloaded' => 4825989705,
                'size' => 4811854335,
                'amount_left' => 0,
                'save_path' => '/home/qbittorrent/Downloads',
            ]]);
            $mock->shouldReceive('getTorrentFiles')->andReturn([]);
        });

        $items = $this->getJson(route('admin.torrents.feed'))
            ->assertOk()
            ->json('items');

        $orphanPayload = collect($items)->firstWhere('id', $orphan->id);

        $this->assertNotNull($orphanPayload);
        $this->assertFalse($orphanPayload['live_found']);
        $this->assertNull($orphanPayload['downloaded_human']);
        $this->assertSame('qBit não retornou esse torrent', $orphanPayload['b2_waiting_qbit_label']);
    }

    public function test_single_torrent_archive_and_restore(): void
    {
        $this->withoutMiddleware();

        $uploaded = $this->makeTorrent([
            'status' => Torrent::STATUS_UPLOADED,
            'progress' => 1,
            'download_progress' => 1,
            'upload_progress' => 1,
            'library_status' => Torrent::LIBRARY_STATUS_SYNCED,
        ]);
        $notFinal = $this->makeTorrent([
            'status' => Torrent::STATUS_COMPLETED,
            'progress' => 1,
            'download_progress' => 1,
        ]);

        $this->post(route('admin.torrents.archive', $uploaded->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($uploaded->fresh()->archived_at);

        $this->post(route('admin.torrents.restore', $uploaded->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($uploaded->fresh()->archived_at);

        $this->post(route('admin.torrents.archive', $notFinal->id))
            ->assertRedirect()
            ->assertSessionHasErrors('archive');

        $this->assertNull($notFinal->fresh()->archived_at);
    }

    private function mockQbitList(): void
    {
        $this->mock(QbitClient::class, function ($mock): void {
            $mock->shouldReceive('listByCategory')->andReturn([]);
        });
    }

    private function makeTorrent(array $overrides = []): Torrent
    {
        static $sequence = 1;

        return Torrent::create(array_merge([
            'name' => 'Torrent ' . $sequence++,
            'source_type' => Torrent::SOURCE_MAGNET,
            'status' => Torrent::STATUS_DOWNLOADING,
            'progress' => 0.5,
            'download_progress' => 0.5,
            'upload_progress' => 0,
            'library_status' => Torrent::LIBRARY_STATUS_PENDING,
            'force_download' => false,
        ], $overrides));
    }
}
