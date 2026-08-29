<?php

namespace Tests\Feature;

use App\Models\Save;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class HbSaveCrossDeviceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_latest_download_uses_user_scope_across_devices(): void
    {
        config()->set('homebrew.min_supported_app_version', null);

        $user = User::factory()->create();

        $this->registerApprovedDevice('AAAAAAAAAAAAAAAA', (int) $user->id, 'device-code-a', 'user-code-a');
        $this->registerApprovedDevice('BBBBBBBBBBBBBBBB', (int) $user->id, 'device-code-b', 'user-code-b');

        $zipBytes = $this->makeZipBytes([
            'slot/main.dat' => 'save-from-device-a',
        ]);

        $path = 'users/' . $user->id . '/0100ABCD0100ABCD/20260307_120000/source-a.zip';
        Storage::disk('saves')->put($path, $zipBytes);

        $save = Save::create([
            'user_id' => $user->id,
            'device_id' => 'AAAAAAAAAAAAAAAA',
            'title_id' => '0100ABCD0100ABCD',
            'game_name' => 'Cross Device Test',
            'slot_name' => '00000000000000000000000000000000',
            'size_bytes' => strlen($zipBytes),
            'sha256' => hash('sha256', $zipBytes),
            'path' => $path,
        ]);

        $response = $this
            ->withHeader('X-Device-ID', 'BBBBBBBBBBBBBBBB')
            ->get('/api/hb/saves/latest?program_id=0100ABCD0100ABCD');

        $response->assertOk();
        $response->assertHeader('X-Program-Id', '0100ABCD0100ABCD');

        $streamed = $response->streamedContent();
        $this->assertNotEmpty($streamed);
        $this->assertSame('PK', substr($streamed, 0, 2));

        $temp = tempnam(sys_get_temp_dir(), 'hb-latest-');
        file_put_contents($temp, $streamed);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($temp) === true);
        $this->assertNotFalse($zip->locateName('.save_meta', ZipArchive::FL_NOCASE));
        $zip->close();
        @unlink($temp);

        $byId = $this
            ->withHeader('X-Device-ID', 'BBBBBBBBBBBBBBBB')
            ->get('/api/hb/saves/' . $save->id . '/download');

        $byId->assertOk();
        $byId->assertHeader('X-NPShop-Backup-Id', (string) $save->id);
    }

    private function registerApprovedDevice(string $deviceId, int $userId, string $deviceCode, string $userCode): void
    {
        DB::table('device_codes')->insert([
            'device_code' => $deviceCode,
            'user_code' => $userCode,
            'device_id' => $deviceId,
            'user_id' => $userId,
            'status' => 'approved',
            'interval_sec' => 5,
            'expires_at' => now()->addDay(),
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeZipBytes(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hb-save-');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }
}
