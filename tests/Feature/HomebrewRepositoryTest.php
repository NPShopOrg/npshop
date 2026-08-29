<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HomebrewRepositoryTest extends TestCase
{
    public function test_latest_nro_redirects_to_github_asset(): void
    {
        Http::fake([
            'https://api.github.com/repos/*/releases/latest' => Http::response([
                'tag_name' => 'v2.0.0',
                'assets' => [
                    [
                        'name' => 'NPShopSwitch.nro',
                        'size' => 123,
                        'browser_download_url' => 'https://github.com/NPShop/NPShopSwitch/releases/download/v2.0.0/NPShopSwitch.nro',
                    ],
                ],
            ]),
        ]);

        $response = $this->get('/latest.nro');

        $response->assertRedirect('https://github.com/NPShop/NPShopSwitch/releases/download/v2.0.0/NPShopSwitch.nro');
    }

    public function test_index_tfl_keeps_basic_auth_required_for_tinfoil_like_requests(): void
    {
        $response = $this->getJson('/index.tfl', [
            'UID' => 'device-001',
            'UAUTH' => str_repeat('A', 16),
            'Version' => '18',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('error', 'missing_basic_auth');
    }
}
