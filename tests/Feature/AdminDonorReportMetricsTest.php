<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\User;
use App\Services\Billing\ProductCatalogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminDonorReportMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_donor_report_counts_cumulative_and_fifty_real_supports_as_premium(): void
    {
        $this->withoutMiddleware();

        $baselineAnnualPlanDonors = $this->countQualifiedSupporters();
        $baselineAnnualPlanTransactions = $this->countQualifyingPayments();
        $baselineMicroSupporters = $this->countMicroSupporters();

        $admin = $this->makeUser([
            'type' => 'super admin',
            'email' => 'admin@example.com',
        ]);

        $supporterWithFifty = $this->makeUser();
        $supporterByAccumulation = $this->makeUser();
        $belowThreshold = $this->makeUser();

        Donation::create([
            'user_id' => $supporterWithFifty->id,
            'amount' => 50.00,
            'status' => 'approved',
            'paid_at' => now()->subDays(5),
        ]);

        Donation::create([
            'user_id' => $supporterByAccumulation->id,
            'amount' => 25.00,
            'status' => 'approved',
            'paid_at' => now()->subDays(12),
        ]);

        Donation::create([
            'user_id' => $supporterByAccumulation->id,
            'amount' => 24.90,
            'status' => 'approved',
            'paid_at' => now()->subDays(3),
        ]);

        Donation::create([
            'user_id' => $belowThreshold->id,
            'amount' => 49.80,
            'status' => 'approved',
            'paid_at' => now()->subDays(2),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.donors.report'));

        $response->assertOk();
        $response->assertViewHas('annualPlanDonors', $baselineAnnualPlanDonors + 2);
        $response->assertViewHas('annualPlanTransactions', $baselineAnnualPlanTransactions + 1);
        $response->assertViewHas('microSupporters', $baselineMicroSupporters + 1);

        $donorRanking = $response->viewData('donorRanking');
        $byUserId = $donorRanking->getCollection()->keyBy('user_id');

        $this->assertEquals(1, (int) $byUserId[$supporterWithFifty->id]->paid_annual);
        $this->assertEquals(1, (int) $byUserId[$supporterWithFifty->id]->qualifying_payments);
        $this->assertEquals(1, (int) $byUserId[$supporterByAccumulation->id]->paid_annual);
        $this->assertEquals(0, (int) $byUserId[$supporterByAccumulation->id]->qualifying_payments);
        $this->assertEquals(0, (int) $byUserId[$belowThreshold->id]->paid_annual);
    }

    private function makeUser(array $overrides = []): User
    {
        static $sequence = 1;

        $user = User::create(array_merge([
            'username' => 'user' . $sequence,
            'name' => 'User ' . $sequence,
            'email' => 'user' . $sequence . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'type' => 'user',
            'lang' => 'pt',
            'remember_token' => Str::random(10),
        ], $overrides));

        $sequence++;

        return $user;
    }

    private function annualSupportThreshold(): float
    {
        return app(ProductCatalogService::class)->annualSupportThreshold();
    }

    private function approvedDonationBase()
    {
        return Donation::query()
            ->where('status', 'approved')
            ->whereNotNull('user_id')
            ->whereNotNull('paid_at');
    }

    private function countQualifiedSupporters(): int
    {
        return (int) DB::query()->fromSub(
            $this->approvedDonationBase()
                ->where('paid_at', '>=', now()->subMonths(12))
                ->groupBy('user_id')
                ->havingRaw('SUM(amount) >= ?', [$this->annualSupportThreshold()]),
            'qualified_supporters'
        )->count();
    }

    private function countQualifyingPayments(): int
    {
        return (int) $this->approvedDonationBase()
            ->where('amount', '>=', $this->annualSupportThreshold())
            ->count();
    }

    private function countMicroSupporters(): int
    {
        $totalDonors = (int) $this->approvedDonationBase()
            ->distinct('user_id')
            ->count('user_id');

        return max($totalDonors - $this->countQualifiedSupporters(), 0);
    }
}
