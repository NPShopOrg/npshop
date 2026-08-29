<?php

namespace Tests\Feature;

use App\Models\User;
use App\Http\Controllers\TranslationController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class TranslationPagesAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->restoreTranslationTables();
        Facade::clearResolvedInstance('auth');

        parent::tearDown();
    }

    public function test_public_translations_page_loads_when_translation_tables_are_missing(): void
    {
        $this->withoutMiddleware();
        $this->dropTranslationTables();

        $response = $this->get(route('translations.public'));

        $response->assertOk();
        $response->assertViewIs('translations.public');
        $response->assertViewHas('translations', fn ($paginator) => $paginator->total() === 0);
    }

    public function test_manage_translations_controller_returns_view_when_translation_tables_are_missing(): void
    {
        $this->dropTranslationTables();

        $admin = $this->makeUser([
            'email' => 'translations-admin@example.com',
            'type' => 'super admin',
        ]);

        Auth::shouldReceive('user')->andReturn($admin);

        $view = app()->call(
            [app(TranslationController::class), 'manage'],
            ['request' => Request::create('/community/translations', 'GET')]
        );

        $this->assertSame('translations.manage', $view->name());
        $this->assertSame(0, $view->getData()['translations']->total());
    }

    public function test_create_translations_controller_returns_view_when_translation_tables_are_missing(): void
    {
        $this->dropTranslationTables();

        $admin = $this->makeUser([
            'email' => 'translations-create-admin@example.com',
            'type' => 'super admin',
        ]);

        Auth::shouldReceive('user')->andReturn($admin);

        $view = app()->call(
            [app(TranslationController::class), 'create'],
            ['request' => Request::create('/translations/create', 'GET')]
        );

        $this->assertSame('translations.create', $view->name());
        $this->assertFalse($view->getData()['translationsAvailable']);
    }

    private function dropTranslationTables(): void
    {
        Schema::dropIfExists('translation_builds');
        Schema::dropIfExists('translations');
    }

    private function restoreTranslationTables(): void
    {
        if (!Schema::hasTable('translations')) {
            Artisan::call('migrate', [
                '--path' => database_path('migrations/2026_03_02_120000_create_translations_table.php'),
                '--realpath' => true,
                '--force' => true,
            ]);
        }

        if (!Schema::hasTable('translation_builds')) {
            Artisan::call('migrate', [
                '--path' => database_path('migrations/2026_03_02_120100_create_translation_builds_table.php'),
                '--realpath' => true,
                '--force' => true,
            ]);
        }
    }

    private function makeUser(array $overrides = []): User
    {
        static $sequence = 1;

        $payload = array_merge([
            'id' => $sequence,
            'username' => 'translationuser' . $sequence,
            'name' => 'Translation User ' . $sequence,
            'email' => 'translationuser' . $sequence . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'type' => 'user',
            'lang' => 'pt',
            'remember_token' => Str::random(10),
        ], $overrides);

        $user = new User();
        $user->forceFill($payload);
        $user->exists = true;

        $sequence++;

        return $user;
    }
}
