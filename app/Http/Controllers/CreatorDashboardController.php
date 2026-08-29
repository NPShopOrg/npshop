<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Services\Billing\ProductCatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreatorDashboardController extends Controller
{
    public function index(Request $request, ProductCatalogService $productCatalogService)
    {
        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        if (!$user->isDivulgador() && !$user->isSuperAdmin()) {
            return redirect()
                ->route('dashboard')
                ->with('warning', 'Área exclusiva para divulgadores.');
        }

        $referralsQuery = $user->referrals()->latest('id');
        $referredUsers = (clone $referralsQuery)
            ->paginate(15)
            ->withQueryString();

        $referredUserIds = $user->referrals()->pluck('id');
        $referredCount = (int) $referredUserIds->count();
        $verifiedCount = (int) $user->referrals()->whereNotNull('email_verified_at')->count();
        $annualSupportThreshold = $productCatalogService->annualSupportThreshold();

        $referralDonationsQuery = Donation::query()
            ->where('referral_user_id', $user->id)
            ->where('status', 'approved')
            ->whereNotNull('paid_at');

        $referredSupportersCount = (int) (clone $referralDonationsQuery)
            ->distinct('user_id')
            ->count('user_id');
        $referralSalesCount = (int) (clone $referralDonationsQuery)->count();
        $referralRevenue = (float) (clone $referralDonationsQuery)->sum('amount');
        $referralCommissionEarned = (float) (clone $referralDonationsQuery)->sum('referral_commission_amount');
        $conversionRate = $referredCount > 0
            ? round(($referredSupportersCount / $referredCount) * 100, 1)
            : 0.0;
        $verifiedRate = $referredCount > 0
            ? round(($verifiedCount / $referredCount) * 100, 1)
            : 0.0;

        $premiumConvertedCount = (int) DB::query()->fromSub(
            Donation::query()
            ->where('referral_user_id', $user->id)
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', now()->subMonths(12))
            ->groupBy('user_id')
            ->havingRaw('SUM(amount) >= ?', [$annualSupportThreshold]),
            'premium_referrals'
        )->count();

        $premiumConversionRate = $referredCount > 0
            ? round(($premiumConvertedCount / $referredCount) * 100, 1)
            : 0.0;
        $buyerToPremiumRate = $referredSupportersCount > 0
            ? round(($premiumConvertedCount / $referredSupportersCount) * 100, 1)
            : 0.0;

        $referralRevenueLast30Days = (float) (clone $referralDonationsQuery)
            ->where('paid_at', '>=', now()->subDays(30))
            ->sum('amount');
        $buyersLast30Days = (int) (clone $referralDonationsQuery)
            ->where('paid_at', '>=', now()->subDays(30))
            ->distinct('user_id')
            ->count('user_id');
        $averageTicket = $referralSalesCount > 0
            ? round($referralRevenue / $referralSalesCount, 2)
            : 0.0;
        $revenuePerLead = $referredCount > 0
            ? round($referralRevenue / $referredCount, 2)
            : 0.0;
        $revenuePerBuyer = $referredSupportersCount > 0
            ? round($referralRevenue / $referredSupportersCount, 2)
            : 0.0;

        $recentReferralDonations = (clone $referralDonationsQuery)
            ->with('user:id,name,email')
            ->latest('paid_at')
            ->limit(10)
            ->get();

        $recentSupportTotals = Donation::query()
            ->whereIn('user_id', $recentReferralDonations->pluck('user_id')->filter()->unique())
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', now()->subMonths(12))
            ->groupBy('user_id')
            ->select('user_id', DB::raw('SUM(amount) as total_amount'))
            ->pluck('total_amount', 'user_id');

        $recentReferralDonations->transform(function (Donation $donation) use ($recentSupportTotals, $annualSupportThreshold) {
            $supportTotal = round((float) ($recentSupportTotals[$donation->user_id] ?? 0), 2);
            $supportStage = $supportTotal >= $annualSupportThreshold
                ? 'premium'
                : ($supportTotal > 0 ? 'warm' : 'new');

            $donation->setAttribute('support_total_12m', $supportTotal);
            $donation->setAttribute('support_stage', $supportStage);

            return $donation;
        });

        $totalPosts = (int) $user->posts()->count();
        $announcementPosts = (int) $user->posts()->where('is_announcement', true)->count();
        $likesReceived = (int) $user->posts()->sum('like_count');

        return view('creator.dashboard', [
            'referredUsers' => $referredUsers,
            'referredCount' => $referredCount,
            'verifiedCount' => $verifiedCount,
            'verifiedRate' => $verifiedRate,
            'referredSupportersCount' => $referredSupportersCount,
            'referralSalesCount' => $referralSalesCount,
            'referralRevenue' => $referralRevenue,
            'referralRevenueLast30Days' => $referralRevenueLast30Days,
            'referralCommissionEarned' => $referralCommissionEarned,
            'referralCommissionBalance' => (float) ($user->referral_commission_balance ?? 0),
            'conversionRate' => $conversionRate,
            'premiumConvertedCount' => $premiumConvertedCount,
            'premiumConversionRate' => $premiumConversionRate,
            'buyerToPremiumRate' => $buyerToPremiumRate,
            'buyersLast30Days' => $buyersLast30Days,
            'averageTicket' => $averageTicket,
            'revenuePerLead' => $revenuePerLead,
            'revenuePerBuyer' => $revenuePerBuyer,
            'annualSupportThreshold' => $annualSupportThreshold,
            'recentReferralDonations' => $recentReferralDonations,
            'totalPosts' => $totalPosts,
            'announcementPosts' => $announcementPosts,
            'likesReceived' => $likesReceived,
            'referralLink' => route('register', ['ref' => (string) $user->referral_code]),
        ]);
    }
}
