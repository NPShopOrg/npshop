<?php

namespace App\Services\Billing;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReferralBenefitService
{
    /**
     * @return array{
     *   referral_code_used:string|null,
     *   referral_user_id:int|null,
     *   referral_discount_applied:float,
     *   referral_bonus_bytes:int,
     *   referral_commission_amount:float
     * }
     */
    public function evaluateCheckout(?User $buyer, ?string $referralCode, float $baseAmount, int $baseBytes): array
    {
        $empty = [
            'referral_code_used' => null,
            'referral_user_id' => null,
            'referral_discount_applied' => 0.0,
            'referral_bonus_bytes' => 0,
            'referral_commission_amount' => 0.0,
        ];

        if (!(bool) config('referrals.enabled', true)) {
            return $empty;
        }

        $code = strtoupper(trim((string) $referralCode));
        if ($code === '') {
            return $empty;
        }

        $referrer = User::query()
            ->whereRaw('UPPER(referral_code) = ?', [$code])
            ->first();

        if (!$referrer) {
            return $empty;
        }

        if (!$referrer->canUseReferralProgram()) {
            return $empty;
        }

        if ($buyer && (int) $buyer->id === (int) $referrer->id) {
            return $empty;
        }

        $minimumAmount = (float) config('referrals.minimum_checkout_amount', 1);
        if ($baseAmount < $minimumAmount) {
            return $empty;
        }

        $buyerDiscountPct = max(0, (float) config('referrals.buyer_discount_pct', 5));
        $buyerBonusPct = max(0, (float) config('referrals.buyer_bonus_data_pct', 10));
        $referrerCommissionPct = max(0, (float) config('referrals.referrer_commission_pct', 10));

        $discount = round($baseAmount * ($buyerDiscountPct / 100), 2);
        $bonusBytes = (int) floor($baseBytes * ($buyerBonusPct / 100));
        $commission = round($baseAmount * ($referrerCommissionPct / 100), 2);

        return [
            'referral_code_used' => $code,
            'referral_user_id' => (int) $referrer->id,
            'referral_discount_applied' => $discount,
            'referral_bonus_bytes' => max(0, $bonusBytes),
            'referral_commission_amount' => max(0, $commission),
        ];
    }

    public function applyCommissionIfNeeded(Donation $donation): void
    {
        if (strtolower((string) $donation->status) !== 'approved' || $donation->paid_at === null) {
            return;
        }

        if (!$donation->referral_user_id || (float) $donation->referral_commission_amount <= 0) {
            return;
        }

        if ($donation->referral_commission_credited_at !== null) {
            return;
        }

        DB::transaction(function () use ($donation) {
            $fresh = Donation::query()->lockForUpdate()->find($donation->id);
            if (!$fresh || $fresh->referral_commission_credited_at !== null) {
                return;
            }

            $referrer = User::query()->lockForUpdate()->find($fresh->referral_user_id);
            if (!$referrer) {
                return;
            }

            $referrer->referral_commission_balance = round(
                (float) ($referrer->referral_commission_balance ?? 0) + (float) $fresh->referral_commission_amount,
                2
            );
            $referrer->save();

            $fresh->referral_commission_credited_at = Carbon::now();
            $fresh->save();
        });
    }
}
