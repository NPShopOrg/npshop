<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferralLinkingTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_link_referral_code_from_profile_after_signup(): void
    {
        $referrer = User::factory()->create([
            'type' => 'divulgador',
            'referral_code' => 'NPREF01',
        ]);
        $user = User::factory()->create([
            'referred_by_user_id' => null,
        ]);

        $this->actingAs($user)
            ->post(route('profile.referral.apply'), [
                'referral_code' => 'NPREF01',
            ])
            ->assertRedirect(route('profile'));

        $this->assertSame((int) $referrer->id, (int) $user->fresh()->referred_by_user_id);
    }

    public function test_user_can_link_by_shareable_endpoint(): void
    {
        $referrer = User::factory()->create([
            'type' => 'divulgador',
            'referral_code' => 'NPREF02',
        ]);
        $user = User::factory()->create([
            'referred_by_user_id' => null,
        ]);

        $this->actingAs($user)
            ->get(route('referral.connect', ['code' => 'NPREF02']))
            ->assertRedirect(route('profile'));

        $this->assertSame((int) $referrer->id, (int) $user->fresh()->referred_by_user_id);
    }

    public function test_user_cannot_relink_if_already_linked(): void
    {
        $referrerA = User::factory()->create([
            'type' => 'divulgador',
            'referral_code' => 'NPREF03',
        ]);
        $referrerB = User::factory()->create([
            'type' => 'divulgador',
            'referral_code' => 'NPREF04',
        ]);
        $user = User::factory()->create([
            'referred_by_user_id' => $referrerA->id,
        ]);

        $this->actingAs($user)
            ->post(route('profile.referral.apply'), [
                'referral_code' => 'NPREF04',
            ])
            ->assertRedirect(route('profile'));

        $this->assertSame((int) $referrerA->id, (int) $user->fresh()->referred_by_user_id);
        $this->assertNotSame((int) $referrerB->id, (int) $user->fresh()->referred_by_user_id);
    }
}

