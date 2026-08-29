<?php

namespace Tests\Feature;

use App\Models\ConsoleState;
use App\Models\DeviceCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminUsersIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_users_index_shows_effective_access_labels(): void
    {
        $admin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'admin-users@example.com',
        ]);

        $temporaryPremium = $this->makeUser([
            'name' => 'Premium Temporario',
            'email' => 'premium-temporario@example.com',
            'premium_granted_from' => now()->subDay()->toDateString(),
            'premium_granted_until' => now()->addDays(10)->toDateString(),
        ]);

        $this->makeUser([
            'name' => 'Usuario Padrao',
            'email' => 'usuario-padrao@example.com',
            'type' => 'user',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee('Premium Temporario');
        $response->assertSee('Premium temporário');
        $response->assertSee('Padrão');
    }

    public function test_admin_users_search_finds_user_by_device_code_device_id(): void
    {
        $admin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'admin-device-code@example.com',
        ]);

        $target = $this->makeUser([
            'name' => 'Usuario Console',
            'email' => 'usuario-console@example.com',
        ]);

        $this->makeUser([
            'name' => 'Outro Usuario',
            'email' => 'outro-usuario@example.com',
        ]);

        DeviceCode::query()->create([
            'user_id' => $target->id,
            'device_id' => 'SW-DEVICE-001',
            'user_code' => 'UCODE001',
            'serial' => 'SERIAL001',
            'status' => 'approved',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index', [
            'search' => 'SW-DEVICE-001',
        ]));

        $response->assertOk();
        $response->assertSee('Usuario Console');
        $response->assertDontSee('Outro Usuario');
        $response->assertSee('SW-DEVICE-001');
    }

    public function test_admin_users_search_finds_user_by_console_state_device_id(): void
    {
        $admin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'admin-console-state@example.com',
        ]);

        $target = $this->makeUser([
            'name' => 'Usuario Estado Console',
            'email' => 'usuario-estado-console@example.com',
        ]);

        $this->makeUser([
            'name' => 'Usuario Sem Console',
            'email' => 'usuario-sem-console@example.com',
        ]);

        ConsoleState::query()->create([
            'user_id' => $target->id,
            'device_id' => 'STATE-DEVICE-002',
            'alias' => 'Switch OLED',
            'last_seen_at' => now(),
            'report_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index', [
            'search' => 'STATE-DEVICE-002',
        ]));

        $response->assertOk();
        $response->assertSee('Usuario Estado Console');
        $response->assertDontSee('Usuario Sem Console');
        $response->assertSee('STATE-DEVICE-002');
    }

    public function test_admin_users_index_filters_by_effective_access(): void
    {
        $admin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'admin-filter@example.com',
        ]);

        $this->makeUser([
            'name' => 'Premium Temporario Filtro',
            'email' => 'premium-temporario-filtro@example.com',
            'premium_granted_from' => now()->subDay()->toDateString(),
            'premium_granted_until' => now()->addDays(10)->toDateString(),
        ]);

        $this->makeUser([
            'name' => 'Usuario Padrao Filtro',
            'email' => 'usuario-padrao-filtro@example.com',
            'type' => 'user',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index', [
            'access' => 'premium_temporario',
        ]));

        $response->assertOk();
        $response->assertSee('Premium Temporario Filtro');
        $response->assertDontSee('Usuario Padrao Filtro');
        $response->assertSee('Filtro ativo');
    }

    public function test_admin_user_show_displays_effective_access_summary(): void
    {
        $admin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'admin-show@example.com',
        ]);

        $target = $this->makeUser([
            'name' => 'Usuario Show Premium',
            'email' => 'usuario-show-premium@example.com',
            'premium_granted_from' => now()->subDay()->toDateString(),
            'premium_granted_until' => now()->addDays(10)->toDateString(),
        ]);

        DeviceCode::query()->create([
            'user_id' => $target->id,
            'device_id' => 'SHOW-DEVICE-009',
            'user_code' => 'SHOW009',
            'serial' => 'SERSHOW009',
            'status' => 'approved',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.show', [
            'id' => $target->id,
            'section' => 'account',
        ]));

        $response->assertOk();
        $response->assertSee('Acesso efetivo');
        $response->assertSee('Premium temporário');
        $response->assertSee('SHOW-DEVICE-009');
    }

    public function test_admin_user_show_consoles_displays_console_telemetry_accounts_and_storage(): void
    {
        $admin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'admin-show-consoles@example.com',
        ]);

        $target = $this->makeUser([
            'name' => 'Usuario Console Telemetria',
            'email' => 'usuario-console-telemetria@example.com',
        ]);

        DeviceCode::query()->create([
            'user_id' => $target->id,
            'device_id' => 'SHOW-DEVICE-TEL-001',
            'user_code' => 'SHOWTEL001',
            'serial' => 'SER-TEL-001',
            'status' => 'approved',
            'switch_model' => 'OLED',
        ]);

        ConsoleState::query()->create([
            'user_id' => $target->id,
            'device_id' => 'SHOW-DEVICE-TEL-001',
            'software_versions' => [
                'hos' => '18.1.0',
                'app' => '2.9.3',
            ],
            'accounts' => [
                ['nickname' => 'Arthur'],
                ['nickname' => 'Player 2'],
            ],
            'installed_games' => [['title' => 'Game A']],
            'installed_saves' => [['title_id' => '0100AAAA0000']],
            'storage_stats' => [
                [
                    'mount' => 'sdmc',
                    'used_bytes' => 2147483648,
                    'total_bytes' => 4294967296,
                ],
            ],
            'last_seen_at' => now(),
            'report_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.show', [
            'id' => $target->id,
            'section' => 'consoles',
        ]));

        $response->assertOk();
        $response->assertSee('Arthur');
        $response->assertSee('Cartão SD');
        $response->assertSee('Sistema: 18.1.0');
        $response->assertSee('Jogos: 1');
        $response->assertSee('Saves: 1');
    }

    public function test_admin_users_index_shows_access_summary_cards(): void
    {
        $admin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'admin-summary@example.com',
        ]);

        $this->makeUser([
            'name' => 'Premium Vitalicio Summary',
            'email' => 'premium-vitalicio-summary@example.com',
            'premium_grant_lifetime' => true,
        ]);

        $this->makeUser([
            'name' => 'Usuario Padrao Summary',
            'email' => 'usuario-padrao-summary@example.com',
            'type' => 'user',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee('Total');
        $response->assertSee('Vitalício');
        $response->assertSee('Padrão');
    }

    public function test_admin_users_index_can_sort_by_last_device_activity(): void
    {
        $admin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'admin-sort@example.com',
        ]);

        $older = $this->makeUser([
            'name' => 'Usuario Device Antigo',
            'email' => 'usuario-device-antigo@example.com',
        ]);

        $newer = $this->makeUser([
            'name' => 'Usuario Device Novo',
            'email' => 'usuario-device-novo@example.com',
        ]);

        ConsoleState::query()->create([
            'user_id' => $older->id,
            'device_id' => 'DEVICE-OLD',
            'alias' => 'Switch Antigo',
            'last_seen_at' => now()->subDays(2),
            'report_at' => now()->subDays(2),
        ]);

        ConsoleState::query()->create([
            'user_id' => $newer->id,
            'device_id' => 'DEVICE-NEW',
            'alias' => 'Switch Novo',
            'last_seen_at' => now(),
            'report_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index', [
            'sort' => 'last_device_active_at',
            'direction' => 'desc',
        ]));

        $response->assertOk();
        $response->assertSeeInOrder(['Usuario Device Novo', 'Usuario Device Antigo']);
    }

    private function makeUser(array $overrides = []): User
    {
        static $sequence = 1;

        $user = User::create(array_merge([
            'username' => 'adminusers' . $sequence,
            'name' => 'Admin Users ' . $sequence,
            'email' => 'adminusers' . $sequence . '@example.com',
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
