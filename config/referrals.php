<?php

return [
    'enabled' => env('REFERRAL_ENABLED', true),
    'code_prefix' => env('REFERRAL_CODE_PREFIX', 'NP'),
    'premium_unlock_sales' => (int) env('REFERRAL_PREMIUM_UNLOCK_SALES', 3),
    'default_premium_plan_code' => env('REFERRAL_DEFAULT_PREMIUM_PLAN_CODE', 'toad'),
    'buyer_discount_pct' => (float) env('REFERRAL_BUYER_DISCOUNT_PCT', 5),
    'buyer_bonus_data_pct' => (float) env('REFERRAL_BUYER_BONUS_DATA_PCT', 10),
    'referrer_commission_pct' => (float) env('REFERRAL_REFERRER_COMMISSION_PCT', 10),
    'minimum_checkout_amount' => (float) env('REFERRAL_MIN_CHECKOUT_AMOUNT', 1),
];

