<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminSwitchLdnRelayAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_switch_ldn_relay_page_is_restricted_to_admin_domain_access(): void
    {
        $regularUser = $this->makeUser([
            'type' => 'user',
            'email' => 'regular@example.com',
        ]);

        $superAdmin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'super@example.com',
        ]);

        $this->actingAs($regularUser)
            ->get(route('admin.switch-ldn-relay.index'))
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->get(route('admin.switch-ldn-relay.index'))
            ->assertOk()
            ->assertSee('Switch LDN Relay');
    }

    private function makeUser(array $overrides = []): User
    {
        static $sequence = 1;

        $user = User::create(array_merge([
            'username' => 'ldn-user' . $sequence,
            'name' => 'LDN User ' . $sequence,
            'email' => 'ldn-user' . $sequence . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'type' => 'user',
            'lang' => 'pt',
            'remember_token' => Str::random(10),
        ], $overrides));

        $sequence++;

        return $user;
    }
}

