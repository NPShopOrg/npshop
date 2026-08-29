<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\User;
use App\Services\UserBadgeService;
use App\Services\UserProfileBadgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserBadgeRulePriorityTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_badge_is_preserved_after_automatic_sync(): void
    {
        $user = User::factory()->create();
        $manualBadge = Badge::query()->create([
            'slug' => 'manual-admin',
            'name' => 'Manual Admin',
            'is_active' => true,
        ]);

        $user->badges()->attach([
            $manualBadge->id => [
                'earned_at' => now(),
                'is_manual' => true,
            ],
        ]);

        app(UserBadgeService::class)->syncForUser($user);

        $this->assertTrue(
            $user->fresh()->badges()->where('badges.id', (int) $manualBadge->id)->exists()
        );
    }

    public function test_supporter_badge_is_granted_for_lifetime_premium_even_without_donations(): void
    {
        $user = User::factory()->create([
            'premium_grant_lifetime' => true,
            'premium_granted_from' => null,
            'premium_granted_until' => null,
        ]);

        app(UserBadgeService::class)->syncForUser($user);

        $supporterBadge = Badge::query()->where('slug', 'supporter')->first();

        $this->assertNotNull($supporterBadge);
        $this->assertTrue(
            $user->fresh()->badges()->where('badges.id', (int) $supporterBadge->id)->exists()
        );
    }

    public function test_lifetime_premium_forces_profile_premium_badge_even_when_forced_type_is_padrao(): void
    {
        $user = User::factory()->create([
            'type' => UserProfileBadgeService::TYPE_PADRAO,
            'premium_grant_lifetime' => true,
            'premium_granted_from' => null,
            'premium_granted_until' => null,
        ]);

        app(UserProfileBadgeService::class)->sync($user, UserProfileBadgeService::TYPE_PADRAO);

        $freshUser = $user->fresh();

        $this->assertSame(UserProfileBadgeService::TYPE_PREMIUM, (string) $freshUser->type);
        $this->assertTrue(
            $freshUser->badges()->where('badges.slug', 'perfil-premium')->exists()
        );
    }
}
