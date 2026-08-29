<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Donation;
use App\Services\Billing\ProductCatalogService;
use App\Services\DonationThankYouService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DonationController extends Controller
{
    private string $mpToken = 'APP_USR-4911402614094130-021913-6e6ba1791d95fdaca24b7a938311aa37-789589475';

    public function __construct(
        private DonationThankYouService $donationThankYouService,
        private ProductCatalogService   $productCatalogService
    ) {
    }

    public function webhook(Request $request)
    {
        $token = $this->mpToken;
        if (!$token) {
            Log::error('Webhook MP: Token não configurado.');
            return response()->json(['error' => 'no_token'], 500);
        }

        $type = $request->input('type') ?? 'payment';

        try {
            // Handle different event types from Mercado Pago
            if ($type === 'subscription_authorized_payment') {
                return $this->handleMpSubscriptionPayment($request, $token);
            }

            if ($type === 'subscription_preapproval') {
                return $this->handleMpPreapprovalStatusChange($request, $token);
            }

            // Default: one-time payment event
            if ($type !== 'payment') {
                return response()->json(['ok' => true]);
            }

            return $this->handleMpPayment($request, $token);
        } catch (\Exception $e) {
            Log::error('Webhook MP Exception: ' . $e->getMessage());
            return response()->json(['error' => 'internal_error'], 500);
        }
    }

    // -------------------------------------------------------------------------
    // One-time payment webhook handler
    // -------------------------------------------------------------------------

    private function handleMpPayment(Request $request, string $token): \Illuminate\Http\JsonResponse
    {
        $paymentId = $request->input('data.id') ?? $request->input('id');

        if (!$paymentId) {
            return response()->json(['ok' => true]);
        }

        $url      = "https://api.mercadopago.com/v1/payments/" . $paymentId;
        $response = $this->mpGet($url, $token);

        if ($response === null) {
            Log::warning("Webhook MP: Erro ao consultar pagamento $paymentId");
            return response()->json(['ok' => true]);
        }

        $payment    = $response;
        $status     = $payment['status'] ?? '';
        $externalRef = $payment['external_reference'] ?? '';
        $amount     = $payment['transaction_amount'] ?? 0;

        if ($status !== 'approved') {
            return response()->json(['ok' => true]);
        }

        if (!$externalRef || !str_starts_with($externalRef, 'user_')) {
            Log::warning("Webhook MP: Pagamento ignorado (sem external_reference válido) ID $paymentId");
            return response()->json(['ok' => true]);
        }

        $receiverId = $payment['collector_id'] ?? null;
        if ($receiverId != env('MERCADOPAGO_USER_ID')) {
            Log::warning("Webhook MP: Pagamento ignorado (receiver mismatch) $paymentId");
            return response()->json(['ok' => true]);
        }

        $referencePayload = $this->productCatalogService->parseExternalReference((string) $externalRef);
        $productType      = $referencePayload['type'] ?? ProductCatalogService::TYPE_DONATION;
        $productCode      = (string) ($referencePayload['code'] ?? '');
        $billingInterval  = (string) ($referencePayload['billing_interval'] ?? ProductCatalogService::INTERVAL_ANNUAL);

        if ($productType === ProductCatalogService::TYPE_DONATION && $productCode === '') {
            $inferredProduct = $this->productCatalogService->inferProductFromAmount((float) $amount);
            if ($inferredProduct) {
                $productType = $inferredProduct['type'];
                $productCode = $inferredProduct['code'];
            }
        }

        $product     = $this->productCatalogService->find($productType, $productCode, $billingInterval);
        $productName = $product['name'] ?? ($productType === ProductCatalogService::TYPE_DONATION ? 'Doação ao Servidor' : 'Produto NPShop');
        $coinsValue  = (float) ($product['coins_value'] ?? 0);

        $referralBonusBytes      = (int) ($referencePayload['referral_bonus_bytes'] ?? 0);
        $bytesGranted            = (int) ($product['bytes'] ?? 0) + max(0, $referralBonusBytes);
        $creditApplied           = ((int) ($referencePayload['credit_cents'] ?? 0)) / 100;
        $referralDiscountApplied = ((int) ($referencePayload['referral_discount_cents'] ?? 0)) / 100;
        $referralCommission      = ((int) ($referencePayload['referral_commission_cents'] ?? 0)) / 100;
        $referralUserId          = (int) ($referencePayload['referral_user_id'] ?? 0);
        $referralCodeUsed        = (string) ($referencePayload['referral_code'] ?? '');

        $payer  = $payment['payer'] ?? [];
        $userId = null;

        if (preg_match('/user_(\d+)/', (string) $externalRef, $m)) {
            $userId = (int) $m[1];
        }

        $paidAt = isset($payment['date_approved'])
            ? \Carbon\Carbon::parse($payment['date_approved'])
            : now();

        $donation = DB::transaction(function () use (
            $paymentId, $userId, $amount, $payment, $status,
            $productType, $productCode, $productName, $billingInterval, $coinsValue,
            $bytesGranted, $creditApplied, $referralCodeUsed, $referralUserId,
            $referralDiscountApplied, $referralBonusBytes, $referralCommission,
            $payer, $paidAt
        ) {
            $donation = Donation::where('transaction_id', $paymentId)->lockForUpdate()->first();

            if ($donation) {
                if (!$donation->paid_at) {
                    $donation->status                   = 'approved';
                    $donation->paid_at                  = $paidAt;
                    $donation->product_type             = $productType;
                    $donation->product_code             = $productCode ?: null;
                    $donation->product_name             = $productName;
                    $donation->billing_interval         = $billingInterval;
                    $donation->bytes_granted            = $bytesGranted;
                    $donation->credits_applied          = $creditApplied;
                    $donation->referral_code_used       = $referralCodeUsed ?: null;
                    $donation->referral_user_id         = $referralUserId > 0 ? $referralUserId : null;
                    $donation->referral_discount_applied= $referralDiscountApplied;
                    $donation->referral_bonus_bytes     = $referralBonusBytes;
                    $donation->referral_commission_amount = $referralCommission;
                    $donation->save();

                    Log::info("Webhook MP: Donation {$donation->id} marcada como paga.");
                }
                return $donation;
            }

            return Donation::create([
                'user_id'                    => $userId,
                'amount'                     => $amount,
                'currency'                   => $payment['currency_id'] ?? 'BRL',
                'status'                     => 'approved',
                'product_type'               => $productType,
                'product_code'               => $productCode ?: null,
                'product_name'               => $productName,
                'billing_interval'           => $billingInterval,
                'coins_value'                => $coinsValue > 0 ? $coinsValue : null,
                'bytes_granted'              => $bytesGranted,
                'credits_applied'            => $creditApplied,
                'referral_code_used'         => $referralCodeUsed ?: null,
                'referral_user_id'           => $referralUserId > 0 ? $referralUserId : null,
                'referral_discount_applied'  => $referralDiscountApplied,
                'referral_bonus_bytes'       => $referralBonusBytes,
                'referral_commission_amount' => $referralCommission,
                'provider'                   => 'mercadopago',
                'transaction_id'             => $paymentId,
                'payer_id'                   => $payer['id'] ?? null,
                'payer_email'                => $payer['email'] ?? null,
                'payer_name'                 => trim(($payer['first_name'] ?? '') . ' ' . ($payer['last_name'] ?? '')),
                'paid_at'                    => $paidAt,
            ]);
        });

        $this->donationThankYouService->sendIfNeeded($donation);
        Cache::forget('donations_total_month');

        Log::info("Webhook MP: Doação de {$amount} (User {$userId}) processada com sucesso.", [
            'billing_interval' => $billingInterval,
        ]);

        return response()->json(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // Monthly subscription payment webhook handler
    // -------------------------------------------------------------------------

    private function handleMpSubscriptionPayment(Request $request, string $token): \Illuminate\Http\JsonResponse
    {
        $authorizedPaymentId = (string) ($request->input('data.id') ?? '');
        if ($authorizedPaymentId === '') {
            return response()->json(['ok' => true]);
        }

        // Idempotency: check by MP authorized_payment id
        $transactionId = 'mp-sub-auth-' . $authorizedPaymentId;
        if (Donation::where('transaction_id', $transactionId)->exists()) {
            Log::info('Webhook MP subscription_authorized_payment: already processed', [
                'authorized_payment_id' => $authorizedPaymentId,
            ]);
            return response()->json(['ok' => true]);
        }

        // Fetch authorized payment details
        $authPayment = $this->mpGet(
            "https://api.mercadopago.com/v1/subscription_authorized_payments/{$authorizedPaymentId}",
            $token
        );

        if ($authPayment === null) {
            Log::warning('Webhook MP: Could not fetch authorized_payment', [
                'authorized_payment_id' => $authorizedPaymentId,
            ]);
            return response()->json(['ok' => true]);
        }

        $status        = (string) ($authPayment['status'] ?? '');
        $preapprovalId = (string) ($authPayment['preapproval_id'] ?? '');
        $amount        = (float) ($authPayment['transaction_amount'] ?? 0);
        $currency      = (string) ($authPayment['currency_id'] ?? 'BRL');

        if ($status !== 'processed') {
            Log::info('Webhook MP subscription_authorized_payment: not yet processed', [
                'authorized_payment_id' => $authorizedPaymentId,
                'status'                => $status,
            ]);
            return response()->json(['ok' => true]);
        }

        if ($preapprovalId === '') {
            Log::warning('Webhook MP subscription_authorized_payment: missing preapproval_id', [
                'authorized_payment_id' => $authorizedPaymentId,
            ]);
            return response()->json(['ok' => true]);
        }

        // Find the original subscription donation
        $originalDonation = Donation::query()
            ->where('mp_preapproval_id', $preapprovalId)
            ->where('billing_interval', ProductCatalogService::INTERVAL_MONTHLY)
            ->orderBy('id')
            ->first();

        if (!$originalDonation) {
            Log::warning('Webhook MP subscription_authorized_payment: no original donation found', [
                'preapproval_id' => $preapprovalId,
            ]);
            return response()->json(['ok' => true]);
        }

        $paidAt = isset($authPayment['date_approved'])
            ? \Carbon\Carbon::parse($authPayment['date_approved'])
            : now();

        $renewalDonation = Donation::create([
            'user_id'           => $originalDonation->user_id,
            'amount'            => $amount,
            'currency'          => $currency,
            'status'            => 'approved',
            'product_type'      => ProductCatalogService::TYPE_PLAN,
            'product_code'      => $originalDonation->product_code,
            'product_name'      => $originalDonation->product_name,
            'billing_interval'  => ProductCatalogService::INTERVAL_MONTHLY,
            'coins_value'       => $originalDonation->coins_value,
            'country_code'      => $originalDonation->country_code,
            'mp_preapproval_id' => $preapprovalId,
            'bytes_granted'     => $originalDonation->bytes_granted,
            'provider'          => 'mercadopago',
            'transaction_id'    => $transactionId,
            'payer_email'       => $originalDonation->payer_email,
            'paid_at'           => $paidAt,
        ]);

        Log::info('MP monthly renewal donation created', [
            'donation_id'    => $renewalDonation->id,
            'user_id'        => $originalDonation->user_id,
            'plan_code'      => $originalDonation->product_code,
            'preapproval_id' => $preapprovalId,
        ]);

        $this->donationThankYouService->sendIfNeeded($renewalDonation);
        Cache::forget('donations_total_month');

        return response()->json(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // Subscription status change (cancellation, pause)
    // -------------------------------------------------------------------------

    private function handleMpPreapprovalStatusChange(Request $request, string $token): \Illuminate\Http\JsonResponse
    {
        $preapprovalId = (string) ($request->input('data.id') ?? '');
        if ($preapprovalId === '') {
            return response()->json(['ok' => true]);
        }

        $preapproval = $this->mpGet(
            "https://api.mercadopago.com/preapproval/{$preapprovalId}",
            $token
        );

        if ($preapproval === null) {
            return response()->json(['ok' => true]);
        }

        $status = (string) ($preapproval['status'] ?? '');

        Log::info('Webhook MP preapproval status change', [
            'preapproval_id' => $preapprovalId,
            'status'         => $status,
        ]);

        // On cancellation: log, but do NOT revoke access. User keeps access until plan_expire_date.
        if (in_array($status, ['cancelled', 'paused'], true)) {
            Log::info("MP subscription {$preapprovalId} is now {$status}. Access preserved until expiry.");
        }

        return response()->json(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // HTTP helper
    // -------------------------------------------------------------------------

    private function mpGet(string $url, string $token): ?array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $token,
            ])->get($url);

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning("MP API GET failed: {$url}", ['status' => $response->status()]);
            return null;
        } catch (\Throwable $e) {
            Log::error("MP API GET exception: {$url}", ['error' => $e->getMessage()]);
            return null;
        }
    }
}
