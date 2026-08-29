<?php

namespace Tests\Unit;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserAnnualSupportStatusSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_keeps_premium_active_for_twelve_months_after_the_donation_that_completed_the_threshold(): void
    {
        Carbon::setTestNow('2026-03-19 12:00:00');

        $user = User::factory()->create();

        $this->insertApprovedDonation($user->id, '2025-03-01 10:00:00', 10.00);
        $this->insertApprovedDonation($user->id, '2025-06-01 10:00:00', 10.00);
        $this->insertApprovedDonation($user->id, '2025-09-01 10:00:00', 10.00);
        $this->insertApprovedDonation($user->id, '2025-12-01 10:00:00', 10.00);
        $this->insertApprovedDonation($user->id, '2026-01-15 10:00:00', 10.00);

        $snapshot = $user->fresh()->annualSupportStatusSnapshot();

        $this->assertTrue($snapshot['is_active']);
        $this->assertSame('2027-01-15', $snapshot['valid_until']?->format('Y-m-d'));
        $this->assertSame(40.0, (float) $snapshot['support_total']);
        $this->assertSame(9.9, (float) $snapshot['remaining']);
        $this->assertTrue($user->fresh()->hasAnnualPremiumAccess());
    }

    public function test_it_expires_after_the_qualifying_window_ends(): void
    {
        Carbon::setTestNow('2027-01-16 12:00:00');

        $user = User::factory()->create();

        $this->insertApprovedDonation($user->id, '2025-03-01 10:00:00', 10.00);
        $this->insertApprovedDonation($user->id, '2025-06-01 10:00:00', 10.00);
        $this->insertApprovedDonation($user->id, '2025-09-01 10:00:00', 10.00);
        $this->insertApprovedDonation($user->id, '2025-12-01 10:00:00', 10.00);
        $this->insertApprovedDonation($user->id, '2026-01-15 10:00:00', 10.00);

        $snapshot = $user->fresh()->annualSupportStatusSnapshot();

        $this->assertFalse($snapshot['is_active']);
        $this->assertSame('2027-01-15', $snapshot['valid_until']?->format('Y-m-d'));
        $this->assertFalse($user->fresh()->hasAnnualPremiumAccess());
    }

    private function insertApprovedDonation(int $userId, string $paidAt, float $amount): void
    {
        DB::table('donations')->insert([
            'user_id' => $userId,
            'amount' => $amount,
            'currency' => 'BRL',
            'status' => 'approved',
            'provider' => 'test',
            'transaction_id' => uniqid('don_', true),
            'paid_at' => Carbon::parse($paidAt),
            'created_at' => Carbon::parse($paidAt),
            'updated_at' => Carbon::parse($paidAt),
        ]);
    }
}
