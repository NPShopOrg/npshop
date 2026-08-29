<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PremiumConsolePreferencePersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_keeps_the_saved_console_preference_even_when_user_is_not_currently_premium(): void
    {
        $user = User::factory()->create([
            'show_premium_library_on_console' => false,
            'premium_grant_lifetime' => false,
            'premium_granted_from' => null,
            'premium_granted_until' => null,
        ]);

        $savedPreference = $user->setPremiumLibraryOnConsole(true);

        $this->assertTrue($savedPreference);
        $this->assertTrue((bool) $user->fresh()->show_premium_library_on_console);
        $this->assertFalse($user->fresh()->shouldShowPremiumLibraryOnConsole());
    }

    public function test_it_restores_the_effective_premium_library_once_the_user_becomes_eligible_again(): void
    {
        $user = User::factory()->create([
            'show_premium_library_on_console' => false,
            'premium_grant_lifetime' => false,
            'premium_granted_from' => null,
            'premium_granted_until' => null,
        ]);

        $user->setPremiumLibraryOnConsole(true);

        $user->premium_grant_lifetime = true;
        $user->save();

        $freshUser = $user->fresh();

        $this->assertTrue((bool) $freshUser->show_premium_library_on_console);
        $this->assertTrue($freshUser->shouldShowPremiumLibraryOnConsole());
    }
}
