<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Models\User;
use App\Services\Billing\CurrencyResolverService;
use App\Services\Billing\ProductCatalogService;
use App\Services\Billing\ReferralBenefitService;
use App\Services\DonationThankYouService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Stripe\Checkout\Session;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Stripe;
use Stripe\Webhook;

class StripePaymentController extends Controller
{
    public function __construct(
        private DonationThankYouService $donationThankYouService,
        private ProductCatalogService $productCatalogService,
        private ReferralBenefitService $referralBenefitService,
        private CurrencyResolverService $currencyResolverService
    ) {
    }

    public function donateWithStripe(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_type'     => 'required|string|in:donation,plan,topup',
            'product_code'     => 'nullable|string|max:64',
            'billing_interval' => 'nullable|string|in:annual,monthly',
            'amount'           => 'nullable|numeric|min:1',
            'referral_code'    => 'nullable|string|max:32',
            'currency'         => 'nullable|string|in:BRL,USD,EUR,GBP',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', $validator->errors()->first());
        }

        $productType     = strtolower((string) $request->input('product_type', ProductCatalogService::TYPE_DONATION));
        $productCode     = strtolower((string) $request->input('product_code', ''));
        $billingInterval = strtolower((string) $request->input('billing_interval', ProductCatalogService::INTERVAL_ANNUAL));
        $checkoutCurrency = $this->resolveCheckoutCurrency($request);
        $countryCode      = $this->currencyResolverService->countryCodeFromRequest($request);

        $resolved = $this->resolveCheckoutProduct($request, $productType, $productCode, $billingInterval);
        if (!$resolved['ok']) {
            return redirect()->back()->with('error', $resolved['message']);
        }

        $chargeAmount             = (float) $resolved['charge_amount'];
        $baseAmount               = (float) $resolved['base_amount'];
        $creditApplied            = (float) $resolved['credit_applied'];
        $productName              = (string) $resolved['product_name'];
        $productBytes             = (int) $resolved['bytes_granted_total'];
        $coinsValue               = (float) ($resolved['coins_value'] ?? $baseAmount);
        $referralCodeUsed         = (string) ($resolved['referral_code_used'] ?? '');
        $referralUserId           = (int) ($resolved['referral_user_id'] ?? 0);
        $referralDiscountApplied  = (float) ($resolved['referral_discount_applied'] ?? 0);
        $referralBonusBytes       = (int) ($resolved['referral_bonus_bytes'] ?? 0);
        $referralCommissionAmount = (float) ($resolved['referral_commission_amount'] ?? 0);

        // Monthly plans cannot use donation credits (credits are for annual plans only)
        if ($billingInterval === ProductCatalogService::INTERVAL_MONTHLY) {
            $creditApplied   = 0.0;
            $chargeAmount    = $baseAmount;
        }

        if ($chargeAmount <= 0 && \Auth::check() && $productType === ProductCatalogService::TYPE_PLAN
            && $billingInterval !== ProductCatalogService::INTERVAL_MONTHLY) {
            $donation = Donation::create([
                'user_id'                  => \Auth::id(),
                'amount'                   => 0,
                'currency'                 => $checkoutCurrency,
                'status'                   => 'approved',
                'product_type'             => $productType,
                'product_code'             => $productCode,
                'product_name'             => $productName,
                'billing_interval'         => $billingInterval,
                'coins_value'              => $coinsValue,
                'country_code'             => $countryCode ?: null,
                'bytes_granted'            => $productBytes,
                'credits_applied'          => $creditApplied,
                'referral_code_used'       => null,
                'referral_user_id'         => null,
                'referral_discount_applied'=> 0,
                'referral_bonus_bytes'     => 0,
                'referral_commission_amount' => 0,
                'provider'                 => 'internal_credit',
                'transaction_id'           => 'credit-plan-' . \Auth::id() . '-' . now()->timestamp,
                'paid_at'                  => now(),
            ]);

            $this->donationThankYouService->sendIfNeeded($donation);

            return redirect()->route('home')->with(
                'success',
                "Plano {$productName} ativado usando crédito de doações dos últimos 12 meses."
            );
        }

        $secretKey = (string) config('services.stripe.secret', '');
        if ($secretKey === '') {
            return redirect()->back()->with('error', 'Pagamento Stripe indisponível no momento.');
        }

        Stripe::setApiKey($secretKey);

        $userId = \Auth::id() ?? 0;
        $externalReference = $this->productCatalogService->buildExternalReference(
            (int) $userId,
            $productType,
            $productCode ?: null,
            (int) round($baseAmount * 100),
            (int) round($creditApplied * 100),
            $referralCodeUsed ?: null,
            $referralUserId > 0 ? $referralUserId : null,
            (int) round($referralDiscountApplied * 100),
            $referralBonusBytes,
            (int) round($referralCommissionAmount * 100),
            $billingInterval
        );

        $isMonthlySubscription = ($billingInterval === ProductCatalogService::INTERVAL_MONTHLY
            && $productType === ProductCatalogService::TYPE_PLAN);

        try {
            $lineItem = [
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => strtolower($checkoutCurrency),
                    'product_data' => ['name' => $productName],
                    'unit_amount'  => (int) round($chargeAmount * 100),
                ],
            ];

            if ($isMonthlySubscription) {
                $lineItem['price_data']['recurring'] = ['interval' => 'month'];
            }

            $payload = [
                'mode'               => $isMonthlySubscription ? 'subscription' : 'payment',
                'line_items'         => [$lineItem],
                'success_url'        => route('donate.stripe.success') . '?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url'         => route('donate.public'),
                'client_reference_id'=> $externalReference,
                'metadata'           => [
                    'external_reference' => $externalReference,
                    'billing_interval'   => $billingInterval,
                    'plan_code'          => $productCode,
                    'coins_value'        => (string) $coinsValue,
                    'country_code'       => $countryCode,
                ],
            ];

            if ($isMonthlySubscription) {
                $payload['subscription_data'] = [
                    'metadata' => [
                        'external_reference' => $externalReference,
                        'billing_interval'   => $billingInterval,
                        'plan_code'          => $productCode,
                        'coins_value'        => (string) $coinsValue,
                        'country_code'       => $countryCode,
                        'user_id'            => (string) $userId,
                    ],
                ];
            }

            if (\Auth::check()) {
                $payload['customer_email'] = (string) \Auth::user()->email;
            }

            $session = Session::create($payload);

            if (empty($session->url)) {
                return redirect()->back()->with('error', 'Falha ao iniciar checkout no Stripe.');
            }

            Log::info('Stripe checkout session created', [
                'user_id'         => $userId,
                'product_code'    => $productCode,
                'billing_interval'=> $billingInterval,
                'currency'        => $checkoutCurrency,
                'amount'          => $chargeAmount,
                'session_id'      => $session->id,
            ]);

            return redirect($session->url);
        } catch (\Throwable $e) {
            Log::error('Stripe checkout create failed', ['error' => $e->getMessage()]);
            return redirect()->back()->with('error', 'Não foi possível iniciar o pagamento via Stripe.');
        }
    }

    public function success(Request $request)
    {
        $sessionId = trim((string) $request->query('session_id', ''));
        if ($sessionId === '') {
            return redirect()->route('donate.public')->with('warning', 'Pagamento concluído, mas sem sessão para confirmar.');
        }

        $secretKey = (string) config('services.stripe.secret', '');
        if ($secretKey === '') {
            return redirect()->route('donate.public')->with('warning', 'Pagamento concluído. Aguarde confirmação.');
        }

        Stripe::setApiKey($secretKey);

        try {
            $this->syncDonationFromSessionId($sessionId);
        } catch (\Throwable $e) {
            Log::error('Stripe success sync failed', [
                'session_id' => $sessionId,
                'error'      => $e->getMessage(),
            ]);
            return redirect()->route('home')->with('success', 'Pagamento recebido. A confirmação será processada em instantes.');
        }

        return redirect()->route('home')->with('success', 'Obrigado pela sua contribuição! Pagamento Stripe confirmado.');
    }

    public function webhook(Request $request)
    {
        $secretKey     = (string) config('services.stripe.secret', '');
        $webhookSecret = (string) config('services.stripe.webhook_secret', '');

        if ($secretKey === '' || $webhookSecret === '') {
            return response()->json(['error' => 'stripe_not_configured'], 500);
        }

        Stripe::setApiKey($secretKey);

        $payload   = (string) $request->getContent();
        $signature = (string) $request->header('Stripe-Signature', '');

        try {
            $event = Webhook::constructEvent($payload, $signature, $webhookSecret);
        } catch (SignatureVerificationException $e) {
            return response()->json(['error' => 'invalid_signature'], 400);
        } catch (\UnexpectedValueException $e) {
            return response()->json(['error' => 'invalid_payload'], 400);
        }

        Log::info('Stripe webhook received', ['type' => $event->type]);

        try {
            match ($event->type) {
                'checkout.session.completed',
                'checkout.session.async_payment_succeeded' => $this->handleCheckoutCompleted($event->data->object),

                'invoice.paid'                             => $this->handleInvoicePaid($event->data->object),
                'invoice.payment_failed'                   => $this->handleInvoicePaymentFailed($event->data->object),

                'customer.subscription.deleted'            => $this->handleSubscriptionDeleted($event->data->object),
                'customer.subscription.updated'            => $this->handleSubscriptionUpdated($event->data->object),

                default => null,
            };
        } catch (\Throwable $e) {
            Log::error('Stripe webhook handler failed', [
                'event' => $event->type,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // Webhook event handlers
    // -------------------------------------------------------------------------

    private function handleCheckoutCompleted(object $session): void
    {
        $sessionId = (string) ($session->id ?? '');
        if ($sessionId === '') {
            return;
        }

        $this->syncDonationFromSessionId($sessionId);
    }

    private function handleInvoicePaid(object $invoice): void
    {
        $subscriptionId = (string) ($invoice->subscription ?? '');
        $billingReason  = (string) ($invoice->billing_reason ?? '');

        // subscription_create is handled by checkout.session.completed; skip to avoid double-grant.
        if ($billingReason === 'subscription_create') {
            return;
        }

        if ($subscriptionId === '') {
            return;
        }

        // Find the original donation for this subscription
        $originalDonation = Donation::query()
            ->where('stripe_subscription_id', $subscriptionId)
            ->where('billing_interval', ProductCatalogService::INTERVAL_MONTHLY)
            ->orderBy('id')
            ->first();

        if (!$originalDonation) {
            Log::warning('Stripe invoice.paid: no matching subscription donation found', [
                'subscription_id' => $subscriptionId,
            ]);
            return;
        }

        // Idempotency: check we haven't already processed this invoice
        $invoiceId = (string) ($invoice->id ?? '');
        if ($invoiceId !== '') {
            $exists = Donation::query()->where('transaction_id', 'stripe-inv-' . $invoiceId)->exists();
            if ($exists) {
                Log::info('Stripe invoice.paid: already processed', ['invoice_id' => $invoiceId]);
                return;
            }
        }

        $amount   = ((int) ($invoice->amount_paid ?? 0)) / 100;
        $currency = strtoupper((string) ($invoice->currency ?? 'USD'));

        $renewalDonation = Donation::create([
            'user_id'                  => $originalDonation->user_id,
            'amount'                   => $amount,
            'currency'                 => $currency,
            'status'                   => 'approved',
            'product_type'             => ProductCatalogService::TYPE_PLAN,
            'product_code'             => $originalDonation->product_code,
            'product_name'             => $originalDonation->product_name,
            'billing_interval'         => ProductCatalogService::INTERVAL_MONTHLY,
            'coins_value'              => $originalDonation->coins_value,
            'country_code'             => $originalDonation->country_code,
            'stripe_subscription_id'   => $subscriptionId,
            'bytes_granted'            => $originalDonation->bytes_granted,
            'credits_applied'          => 0,
            'provider'                 => 'stripe',
            'transaction_id'           => $invoiceId !== '' ? 'stripe-inv-' . $invoiceId : 'stripe-sub-renewal-' . $subscriptionId . '-' . now()->timestamp,
            'payer_email'              => $originalDonation->payer_email,
            'paid_at'                  => Carbon::createFromTimestamp((int) ($invoice->status_transitions->paid_at ?? now()->timestamp)),
        ]);

        Log::info('Stripe monthly renewal donation created', [
            'donation_id'      => $renewalDonation->id,
            'user_id'          => $originalDonation->user_id,
            'plan_code'        => $originalDonation->product_code,
            'subscription_id'  => $subscriptionId,
        ]);

        $this->donationThankYouService->sendIfNeeded($renewalDonation);
    }

    private function handleInvoicePaymentFailed(object $invoice): void
    {
        $subscriptionId = (string) ($invoice->subscription ?? '');
        Log::warning('Stripe invoice payment failed', [
            'subscription_id' => $subscriptionId,
            'invoice_id'      => (string) ($invoice->id ?? ''),
            'customer'        => (string) ($invoice->customer ?? ''),
        ]);
        // No benefits revoked — user keeps access until expiry date.
    }

    private function handleSubscriptionDeleted(object $subscription): void
    {
        $subscriptionId = (string) ($subscription->id ?? '');
        Log::info('Stripe subscription cancelled', [
            'subscription_id' => $subscriptionId,
        ]);
        // Access is preserved until plan_expire_date naturally expires.
        // No action needed — we do not revoke access on cancellation.
    }

    private function handleSubscriptionUpdated(object $subscription): void
    {
        Log::info('Stripe subscription updated', [
            'subscription_id' => (string) ($subscription->id ?? ''),
            'status'          => (string) ($subscription->status ?? ''),
        ]);
    }

    // -------------------------------------------------------------------------
    // Sync helpers
    // -------------------------------------------------------------------------

    private function syncDonationFromSessionId(string $sessionId): void
    {
        $session = Session::retrieve([
            'id'     => $sessionId,
            'expand' => ['payment_intent', 'customer_details', 'subscription'],
        ]);

        $isSubscription = (string) ($session->mode ?? '') === 'subscription';

        // For subscriptions, consider the session complete when subscription exists
        if (!$isSubscription && ($session->payment_status ?? '') !== 'paid') {
            return;
        }
        if ($isSubscription && empty($session->subscription)) {
            return;
        }

        $subscriptionId = $isSubscription
            ? (is_object($session->subscription) ? (string) $session->subscription->id : (string) $session->subscription)
            : null;

        // Idempotency key: payment_intent id for one-time, subscription id for recurring
        $paymentIntentId = (string) ($session->payment_intent->id ?? (is_string($session->payment_intent) ? $session->payment_intent : ''));
        $transactionId   = $isSubscription
            ? 'stripe-sub-' . $subscriptionId
            : ($paymentIntentId !== '' ? $paymentIntentId : $sessionId);

        $existing = Donation::query()->where('transaction_id', $transactionId)->first();
        if ($existing) {
            if (!$existing->paid_at) {
                $existing->status  = 'approved';
                $existing->paid_at = now();
                $existing->save();
                $this->donationThankYouService->sendIfNeeded($existing);
            }
            return;
        }

        $externalReference = (string) ($session->client_reference_id ?? '');
        if ($externalReference === '') {
            $externalReference = (string) (($session->metadata->external_reference ?? '') ?: '');
        }

        $referencePayload = $this->productCatalogService->parseExternalReference($externalReference);
        $productType      = $referencePayload['type'] ?? ProductCatalogService::TYPE_DONATION;
        $productCode      = (string) ($referencePayload['code'] ?? '');
        $billingInterval  = (string) ($referencePayload['billing_interval'] ?? ProductCatalogService::INTERVAL_ANNUAL);
        $coinsValue       = (float) (($session->metadata->coins_value ?? null) ?: 0);
        $countryCode      = strtoupper(trim((string) ($session->metadata->country_code ?? '')));

        $amount = ((int) ($session->amount_total ?? 0)) / 100;

        // Legacy fallback: infer product from amount only for annual/one-time
        if ($productType === ProductCatalogService::TYPE_DONATION && $productCode === '' && !$isSubscription) {
            $inferredProduct = $this->productCatalogService->inferProductFromAmount((float) $amount);
            if ($inferredProduct) {
                $productType = $inferredProduct['type'];
                $productCode = $inferredProduct['code'];
            }
        }

        $product = $this->productCatalogService->find($productType, $productCode, $billingInterval);
        $productName      = $product['name'] ?? ($productType === ProductCatalogService::TYPE_DONATION ? 'Doação ao Servidor' : 'Produto NPShop');
        $referralBonusBytes       = (int) ($referencePayload['referral_bonus_bytes'] ?? 0);
        $bytesGranted             = (int) ($product['bytes'] ?? 0) + max(0, $referralBonusBytes);
        $creditApplied            = ((int) ($referencePayload['credit_cents'] ?? 0)) / 100;
        $referralDiscountApplied  = ((int) ($referencePayload['referral_discount_cents'] ?? 0)) / 100;
        $referralCommissionAmount = ((int) ($referencePayload['referral_commission_cents'] ?? 0)) / 100;
        $referralUserId           = (int) ($referencePayload['referral_user_id'] ?? 0);
        $referralCodeUsed         = (string) ($referencePayload['referral_code'] ?? '');

        $userId     = (int) ($referencePayload['user_id'] ?? 0);
        $payerEmail = mb_strtolower(trim((string) ($session->customer_details->email ?? '')));
        if ($userId <= 0 && $payerEmail !== '') {
            $userId = (int) (User::query()->whereRaw('LOWER(email) = ?', [$payerEmail])->value('id') ?? 0);
        }

        $paidAt = isset($session->created)
            ? Carbon::createFromTimestamp((int) $session->created)
            : now();

        if ($coinsValue <= 0) {
            $coinsValue = (float) ($product['coins_value'] ?? $amount);
        }

        $donation = Donation::create([
            'user_id'                  => $userId > 0 ? $userId : null,
            'amount'                   => (float) $amount,
            'currency'                 => strtoupper((string) ($session->currency ?? 'USD')),
            'status'                   => 'approved',
            'product_type'             => $productType,
            'product_code'             => $productCode ?: null,
            'product_name'             => $productName,
            'billing_interval'         => $billingInterval,
            'coins_value'              => $coinsValue > 0 ? $coinsValue : null,
            'country_code'             => $countryCode !== '' ? $countryCode : null,
            'stripe_subscription_id'   => $subscriptionId,
            'bytes_granted'            => $bytesGranted,
            'credits_applied'          => $creditApplied,
            'referral_code_used'       => $referralCodeUsed ?: null,
            'referral_user_id'         => $referralUserId > 0 ? $referralUserId : null,
            'referral_discount_applied'=> $referralDiscountApplied,
            'referral_bonus_bytes'     => $referralBonusBytes,
            'referral_commission_amount'=> $referralCommissionAmount,
            'provider'                 => 'stripe',
            'transaction_id'           => $transactionId,
            'payer_id'                 => (string) ($session->customer ?? ''),
            'payer_email'              => $payerEmail !== '' ? $payerEmail : null,
            'payer_name'               => trim((string) ($session->customer_details->name ?? '')) ?: null,
            'paid_at'                  => $paidAt,
        ]);

        Log::info('Stripe donation synced', [
            'donation_id'      => $donation->id,
            'billing_interval' => $billingInterval,
            'product_code'     => $productCode,
            'currency'         => $donation->currency,
        ]);

        $this->donationThankYouService->sendIfNeeded($donation);
    }

    // -------------------------------------------------------------------------
    // Checkout product resolution
    // -------------------------------------------------------------------------

    private function resolveCheckoutProduct(
        Request $request,
        string $productType,
        string $productCode,
        string $billingInterval = ProductCatalogService::INTERVAL_ANNUAL
    ): array {
        $buyer       = \Auth::user();
        $referralCode = trim((string) $request->input('referral_code', ''));

        if ($productType === ProductCatalogService::TYPE_DONATION) {
            $amount = (float) $request->input('amount', 0);
            if ($amount < 1) {
                return ['ok' => false, 'message' => 'Informe um valor válido para doação.'];
            }

            $referral = $this->referralBenefitService->evaluateCheckout($buyer, $referralCode, $amount, 0);
            $discount = min($amount, (float) ($referral['referral_discount_applied'] ?? 0));

            return [
                'ok'                         => true,
                'product_name'               => 'Doação ao Servidor',
                'base_amount'                => $amount,
                'charge_amount'              => max(0, round($amount - $discount, 2)),
                'credit_applied'             => 0.0,
                'coins_value'                => $amount,
                'bytes_granted_total'        => 0,
                'referral_code_used'         => $referral['referral_code_used'] ?? null,
                'referral_user_id'           => (int) ($referral['referral_user_id'] ?? 0),
                'referral_discount_applied'  => $discount,
                'referral_bonus_bytes'       => 0,
                'referral_commission_amount' => (float) ($referral['referral_commission_amount'] ?? 0),
            ];
        }

        $product = $this->productCatalogService->find($productType, $productCode, $billingInterval);
        if (!$product) {
            return ['ok' => false, 'message' => 'Produto inválido.'];
        }

        $base       = (float) ($product['price'] ?? 0);
        $coinsValue = (float) ($product['coins_value'] ?? $base);
        $credit     = 0.0;

        // Donation credits only apply to annual plans
        if ($productType === ProductCatalogService::TYPE_PLAN
            && $billingInterval === ProductCatalogService::INTERVAL_ANNUAL
            && \Auth::check()) {
            $user       = \Auth::user();
            $activePlan = strtolower((string) ($user->subscription_plan_code ?? ''));
            $hasActivePlan = $activePlan !== ''
                && !empty($user->plan_expire_date)
                && \Carbon\Carbon::parse($user->plan_expire_date)->endOfDay()->isFuture();

            if ($hasActivePlan && $this->isPlanDowngrade($activePlan, $productCode)) {
                return ['ok' => false, 'message' => 'Downgrade não está disponível enquanto há plano ativo.'];
            }

            $isUpgrade = $hasActivePlan && $this->isPlanUpgrade($activePlan, $productCode);

            if (!$hasActivePlan || $activePlan === $productCode || $isUpgrade) {
                $credit = $this->resolveDonationCredit((int) \Auth::id(), $isUpgrade);
                $credit = min($credit, $base);
            }
        }

        $baseBytes  = (int) ($product['bytes'] ?? 0);
        $referral   = $this->referralBenefitService->evaluateCheckout($buyer, $referralCode, $base, $baseBytes);
        $referralDiscount   = min(max(0, (float) ($referral['referral_discount_applied'] ?? 0)), max(0, $base - $credit));
        $referralBonusBytes = max(0, (int) ($referral['referral_bonus_bytes'] ?? 0));

        $intervalLabel = $billingInterval === ProductCatalogService::INTERVAL_MONTHLY ? 'mensal' : 'anual';
        $productLabel  = $productType === ProductCatalogService::TYPE_PLAN
            ? "Plano {$intervalLabel} {$product['name']}"
            : "Pacote de dados {$product['name']}";

        return [
            'ok'                         => true,
            'product_name'               => $productLabel . ' NPShop',
            'base_amount'                => $base,
            'charge_amount'              => max(0, round($base - $credit - $referralDiscount, 2)),
            'credit_applied'             => round($credit, 2),
            'coins_value'                => $coinsValue,
            'bytes_granted_total'        => $baseBytes + $referralBonusBytes,
            'referral_code_used'         => $referral['referral_code_used'] ?? null,
            'referral_user_id'           => (int) ($referral['referral_user_id'] ?? 0),
            'referral_discount_applied'  => round($referralDiscount, 2),
            'referral_bonus_bytes'       => $referralBonusBytes,
            'referral_commission_amount' => (float) ($referral['referral_commission_amount'] ?? 0),
        ];
    }

    private function resolveCheckoutCurrency(Request $request): string
    {
        // Explicit override from form (advanced users / admin)
        $requested = strtoupper(trim((string) $request->input('currency', '')));
        if (in_array($requested, ['BRL', 'USD', 'EUR', 'GBP'], true)) {
            return $requested;
        }

        return $this->currencyResolverService->resolveFromRequest($request);
    }

    private function resolveDonationCredit(int $userId, bool $includePlanPayments = false): float
    {
        $eligibleTypes = [ProductCatalogService::TYPE_DONATION];
        if ($includePlanPayments) {
            $eligibleTypes[] = ProductCatalogService::TYPE_PLAN;
        }

        $directCredit = (float) Donation::query()
            ->where('user_id', $userId)
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', now()->subMonths(12))
            ->where(function ($query) use ($eligibleTypes) {
                $query->whereNull('product_type')
                    ->orWhereIn('product_type', $eligibleTypes);
            })
            ->sum('amount');

        $commissionBalance = (float) User::query()
            ->whereKey($userId)
            ->value('referral_commission_balance');

        return round($directCredit + max(0, $commissionBalance), 2);
    }

    private function isPlanUpgrade(string $currentPlanCode, string $targetPlanCode): bool
    {
        $plans         = (array) config('npshop_products.annual_plans', []);
        $currentPrice  = (float) (($plans[$currentPlanCode]['price'] ?? 0));
        $targetPrice   = (float) (($plans[$targetPlanCode]['price'] ?? 0));

        return $currentPrice > 0 && $targetPrice > $currentPrice;
    }

    private function isPlanDowngrade(string $currentPlanCode, string $targetPlanCode): bool
    {
        $plans        = (array) config('npshop_products.annual_plans', []);
        $currentPrice = (float) (($plans[$currentPlanCode]['price'] ?? 0));
        $targetPrice  = (float) (($plans[$targetPlanCode]['price'] ?? 0));

        return $currentPrice > 0 && $targetPrice > 0 && $targetPrice < $currentPrice;
    }
}
