<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Models\MonthlyPlanId;
use App\Services\Billing\CurrencyResolverService;
use App\Services\Billing\ProductCatalogService;
use App\Services\Billing\ReferralBenefitService;
use App\Models\Utility;
use App\Services\DonationTransparencyService;
use App\Services\DonationThankYouService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use MercadoPago;

class MercadoPaymentController extends Controller
{
    private string $token        = '';
    private string $is_enabled   = 'on';
    private string $currancy     = 'BRL';
    private string $mode         = 'live';

    public function __construct(
        private DonationThankYouService    $donationThankYouService,
        private ProductCatalogService      $productCatalogService,
        private ReferralBenefitService     $referralBenefitService,
        private DonationTransparencyService $donationTransparencyService,
        private CurrencyResolverService    $currencyResolverService
    ) {
    }

    public function publicDonatePage()
    {
        $snapshot              = $this->donationTransparencyService->monthlySnapshot();
        $annualHistory         = $this->donationTransparencyService->annualHistory((int) now()->year);
        $costBreakdown         = $this->donationTransparencyService->costBreakdown();
        $premiumSupportSnapshot = auth()->check() ? auth()->user()->annualSupportStatusSnapshot() : null;

        $currency     = $this->currencyResolverService->resolveFromRequest(request());
        $countryCode  = $this->currencyResolverService->countryCodeFromRequest(request());
        $monthlyPlans = $this->productCatalogService->monthlyPlans();
        $annualPlans  = $this->productCatalogService->annualPlans();

        return view('donate.public', [
            'total'                  => (float) ($snapshot['raised'] ?? 0),
            'goal'                   => (float) ($snapshot['target_display'] ?? 0),
            'percent'                => (float) ($snapshot['progress_percent'] ?? 0),
            'supportersCount'        => (int) ($snapshot['supporters'] ?? 0),
            'baseGoal'               => (float) ($snapshot['base_goal'] ?? 0),
            'carryover'              => (float) ($snapshot['carryover_in'] ?? 0),
            'carryoverNote'          => $snapshot['carryover_note'] ?? null,
            'annualHistory'          => $annualHistory,
            'costBreakdown'          => $costBreakdown,
            'premiumSupportSnapshot' => $premiumSupportSnapshot,
            'currency'               => $currency,
            'countryCode'            => $countryCode,
            'monthlyPlans'           => $monthlyPlans,
            'annualPlans'            => $annualPlans,
        ]);
    }

    public function plansPage()
    {
        return redirect()->route('donate.public');
    }

    // -------------------------------------------------------------------------
    // One-time checkout (existing flow, unchanged behaviour)
    // -------------------------------------------------------------------------

    public function donateWithMercado(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_type'     => 'required|string|in:donation,plan,topup',
            'product_code'     => 'nullable|string|max:64',
            'billing_interval' => 'nullable|string|in:annual,monthly',
            'amount'           => 'nullable|numeric|min:1',
            'referral_code'    => 'nullable|string|max:32',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', $validator->errors()->first());
        }

        $productType     = strtolower((string) $request->input('product_type', ProductCatalogService::TYPE_DONATION));
        $productCode     = strtolower((string) $request->input('product_code', ''));
        $billingInterval = strtolower((string) $request->input('billing_interval', ProductCatalogService::INTERVAL_ANNUAL));

        if ($billingInterval === ProductCatalogService::INTERVAL_MONTHLY
            && $productType === ProductCatalogService::TYPE_PLAN) {
            return $this->initiateMonthlySubscription($request, $productCode);
        }

        $resolved = $this->resolveCheckoutProduct($request, $productType, $productCode);
        if (!$resolved['ok']) {
            return redirect()->back()->with('error', $resolved['message']);
        }

        $chargeAmount             = (float) $resolved['charge_amount'];
        $baseAmount               = (float) $resolved['base_amount'];
        $creditApplied            = (float) $resolved['credit_applied'];
        $productName              = (string) $resolved['product_name'];
        $productBytes             = (int) $resolved['bytes_granted_total'];
        $referralCodeUsed         = (string) ($resolved['referral_code_used'] ?? '');
        $referralUserId           = (int) ($resolved['referral_user_id'] ?? 0);
        $referralDiscountApplied  = (float) ($resolved['referral_discount_applied'] ?? 0);
        $referralBonusBytes       = (int) ($resolved['referral_bonus_bytes'] ?? 0);
        $referralCommissionAmount = (float) ($resolved['referral_commission_amount'] ?? 0);

        if ($chargeAmount <= 0 && \Auth::check() && $productType === ProductCatalogService::TYPE_PLAN) {
            $donation = Donation::create([
                'user_id'                  => \Auth::id(),
                'amount'                   => 0,
                'currency'                 => 'BRL',
                'status'                   => 'approved',
                'product_type'             => $productType,
                'product_code'             => $productCode,
                'product_name'             => $productName,
                'billing_interval'         => ProductCatalogService::INTERVAL_ANNUAL,
                'bytes_granted'            => $productBytes,
                'credits_applied'          => $creditApplied,
                'referral_code_used'       => null,
                'referral_user_id'         => null,
                'referral_discount_applied'=> 0,
                'referral_bonus_bytes'     => 0,
                'referral_commission_amount'=> 0,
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

        $this->getPaymentSettings();
        if (empty($this->token)) {
            return redirect()->back()->with('error', 'Pagamento indisponivel no momento. Token do Mercado Pago nao configurado.');
        }

        \MercadoPago\SDK::setAccessToken($this->token);
        try {
            $preference = new \MercadoPago\Preference();
            $item = new \MercadoPago\Item();
            $item->title      = $productName;
            $item->quantity   = 1;
            $item->currency_id = 'BRL';
            $item->unit_price  = $chargeAmount;

            $preference->items = [$item];

            $preference->back_urls = [
                'success' => route('donate.mercado.callback', ['flag' => 'success']),
                'failure' => route('donate.mercado.callback', ['flag' => 'failure']),
                'pending' => route('donate.mercado.callback', ['flag' => 'pending']),
            ];
            $preference->auto_return = 'approved';

            $userId = \Auth::id() ?? 0;
            $preference->external_reference = $this->productCatalogService->buildExternalReference(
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
                ProductCatalogService::INTERVAL_ANNUAL
            );

            if (\Auth::check()) {
                $payer        = new \MercadoPago\Payer();
                $payer->name  = \Auth::user()->name;
                $payer->email = \Auth::user()->email;
                $preference->payer = $payer;
            }
            $preference->save();

            $redirectUrl = $this->mode === 'live'
                ? ($preference->init_point ?? null)
                : ($preference->sandbox_init_point ?? $preference->init_point ?? null);

            if (empty($redirectUrl)) {
                return redirect()->back()->with('error', 'Falha ao iniciar pagamento no Mercado Pago.');
            }
            return redirect($redirectUrl);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    // -------------------------------------------------------------------------
    // Monthly subscription via MP Preapproval
    // -------------------------------------------------------------------------

    private function initiateMonthlySubscription(Request $request, string $productCode): \Illuminate\Http\RedirectResponse
    {
        $this->getPaymentSettings();
        if (empty($this->token)) {
            return redirect()->back()->with('error', 'Pagamento indisponível no momento.');
        }

        if (!\Auth::check()) {
            return redirect()->back()->with('error', 'Você precisa estar logado para assinar um plano mensal.');
        }

        $plan = $this->productCatalogService->find(ProductCatalogService::TYPE_PLAN, $productCode, ProductCatalogService::INTERVAL_MONTHLY);
        if (!$plan) {
            return redirect()->back()->with('error', 'Plano mensal inválido.');
        }

        $coinsValue  = (float) ($plan['coins_value'] ?? 0);
        $monthlyBytes = (int) ($plan['bytes'] ?? 0);
        $planName    = $plan['name'] . ' Mensal NPShop';
        $user        = \Auth::user();
        $countryCode = $this->currencyResolverService->countryCodeFromRequest($request);

        // MP subscriptions only support BRL in this integration
        $chargeAmount = $coinsValue;

        $externalReference = $this->productCatalogService->buildExternalReference(
            (int) $user->id,
            ProductCatalogService::TYPE_PLAN,
            $productCode,
            (int) round($coinsValue * 100),
            0,
            null,
            null,
            0,
            0,
            0,
            ProductCatalogService::INTERVAL_MONTHLY
        );

        // Get or create the preapproval plan for this plan code in BRL
        $preapprovalPlanId = $this->resolveOrCreateMpPreapprovalPlan($productCode, $planName, $chargeAmount);
        if ($preapprovalPlanId === null) {
            return redirect()->back()->with('error', 'Não foi possível configurar o plano de assinatura. Tente o Stripe.');
        }

        // Create preapproval (subscription) for this user
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type'  => 'application/json',
            ])->post('https://api.mercadopago.com/preapproval', [
                'preapproval_plan_id' => $preapprovalPlanId,
                'payer_email'         => $user->email,
                'external_reference'  => $externalReference,
                'back_url'            => route('donate.mercado.callback', ['flag' => 'success']),
            ]);

            if (!$response->successful()) {
                Log::error('MP preapproval creation failed', [
                    'status'    => $response->status(),
                    'body'      => $response->body(),
                    'plan_code' => $productCode,
                ]);
                return redirect()->back()->with('error', 'Falha ao criar assinatura no Mercado Pago. Tente o Stripe.');
            }

            $data        = $response->json();
            $preapprovalId = (string) ($data['id'] ?? '');
            $initPoint   = (string) ($data['init_point'] ?? '');

            if ($preapprovalId === '' || $initPoint === '') {
                return redirect()->back()->with('error', 'Resposta inválida do Mercado Pago.');
            }

            // Record a pending donation so we can track this subscription
            Donation::create([
                'user_id'          => $user->id,
                'amount'           => $chargeAmount,
                'currency'         => 'BRL',
                'status'           => 'pending',
                'product_type'     => ProductCatalogService::TYPE_PLAN,
                'product_code'     => $productCode,
                'product_name'     => $planName,
                'billing_interval' => ProductCatalogService::INTERVAL_MONTHLY,
                'coins_value'      => $coinsValue,
                'country_code'     => $countryCode ?: null,
                'mp_preapproval_id'=> $preapprovalId,
                'bytes_granted'    => $monthlyBytes,
                'provider'         => 'mercadopago',
                'transaction_id'   => 'mp-sub-pending-' . $preapprovalId,
                'payer_email'      => $user->email,
            ]);

            Log::info('MP monthly subscription initiated', [
                'user_id'        => $user->id,
                'plan_code'      => $productCode,
                'preapproval_id' => $preapprovalId,
            ]);

            return redirect($initPoint);
        } catch (\Throwable $e) {
            Log::error('MP preapproval request exception', ['error' => $e->getMessage()]);
            return redirect()->back()->with('error', 'Erro ao conectar com o Mercado Pago. Tente novamente.');
        }
    }

    /**
     * Returns the preapproval_plan_id for the given plan, creating it if it doesn't exist yet.
     */
    private function resolveOrCreateMpPreapprovalPlan(string $planCode, string $planName, float $amount): ?string
    {
        $existing = MonthlyPlanId::findOrNull($planCode, 'mercadopago', 'BRL');
        if ($existing) {
            return $existing->external_plan_id;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type'  => 'application/json',
            ])->post('https://api.mercadopago.com/preapproval_plan', [
                'reason'         => $planName,
                'auto_recurring' => [
                    'frequency'          => 1,
                    'frequency_type'     => 'months',
                    'transaction_amount' => $amount,
                    'currency_id'        => 'BRL',
                ],
                'back_url' => route('donate.mercado.callback', ['flag' => 'success']),
                'status'   => 'active',
            ]);

            if (!$response->successful()) {
                Log::error('MP preapproval_plan creation failed', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return null;
            }

            $planId = (string) ($response->json('id') ?? '');
            if ($planId === '') {
                return null;
            }

            MonthlyPlanId::upsertPlanId($planCode, 'mercadopago', 'BRL', $planId);

            Log::info('MP preapproval_plan created and stored', [
                'plan_code' => $planCode,
                'plan_id'   => $planId,
            ]);

            return $planId;
        } catch (\Throwable $e) {
            Log::error('MP preapproval_plan request exception', ['error' => $e->getMessage()]);
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // Callback after MP redirect (one-time payments and subscription approvals)
    // -------------------------------------------------------------------------

    public function donateCallback(Request $request)
    {
        $this->getPaymentSettings();

        if ($request->flag === 'success' || $request->collection_status === 'approved') {

            $paramId = $request->collection_id ?? $request->payment_id;

            if ($paramId) {
                $exists = Donation::where('transaction_id', (string) $paramId)->exists();

                if (!$exists) {
                    try {
                        \MercadoPago\SDK::setAccessToken($this->token);
                        $payment = \MercadoPago\Payment::find_by_id($paramId);

                        if ($payment && $payment->status === 'approved') {
                            $this->createDonationFromMpPayment($payment);
                        }
                    } catch (\Exception $e) {
                        Log::error('Erro ao consultar pagamento no callback: ' . $e->getMessage());
                    }
                }
            }

            \App\Jobs\SyncMercadoPagoDonationsJob::dispatch()->onQueue('critical');
            \Illuminate\Support\Facades\Cache::forget('donations_total_month');

            return redirect()->route('home')->with('success', 'Obrigado! O pagamento foi processado e os benefícios serão ativados em instantes.');
        } elseif ($request->flag === 'pending') {
            return redirect()->route('home')->with('warning', 'Sua assinatura está pendente de aprovação. Obrigado!');
        } else {
            return redirect()->route('home')->with('error', 'O pagamento falhou ou foi cancelado.');
        }
    }

    /**
     * Create or update a Donation from a MercadoPago Payment object.
     * Used by both donateCallback and the webhook.
     */
    public function createDonationFromMpPayment(object $payment): ?Donation
    {
        $paramId = (string) ($payment->id ?? '');
        if ($paramId === '') {
            return null;
        }

        $referencePayload = $this->productCatalogService->parseExternalReference((string) ($payment->external_reference ?? ''));
        $userId           = (int) ($referencePayload['user_id'] ?? 0);
        $productType      = $referencePayload['type'] ?: ProductCatalogService::TYPE_DONATION;
        $productCode      = (string) ($referencePayload['code'] ?? '');
        $billingInterval  = (string) ($referencePayload['billing_interval'] ?? ProductCatalogService::INTERVAL_ANNUAL);

        if ($productType === ProductCatalogService::TYPE_DONATION && $productCode === '') {
            $inferredProduct = $this->productCatalogService->inferProductFromAmount((float) ($payment->transaction_amount ?? 0));
            if ($inferredProduct) {
                $productType = $inferredProduct['type'];
                $productCode = $inferredProduct['code'];
            }
        }

        $product    = $this->productCatalogService->find($productType, $productCode, $billingInterval);
        $productName = $product['name'] ?? ($productType === ProductCatalogService::TYPE_DONATION ? 'Doação ao Servidor' : 'Produto NPShop');
        $coinsValue  = (float) ($product['coins_value'] ?? 0);

        $referralBonusBytes      = (int) ($referencePayload['referral_bonus_bytes'] ?? 0);
        $bytesGranted            = (int) ($product['bytes'] ?? 0) + max(0, $referralBonusBytes);
        $creditApplied           = ((int) ($referencePayload['credit_cents'] ?? 0)) / 100;
        $referralDiscountApplied = ((int) ($referencePayload['referral_discount_cents'] ?? 0)) / 100;
        $referralCommission      = ((int) ($referencePayload['referral_commission_cents'] ?? 0)) / 100;
        $referralUserId          = (int) ($referencePayload['referral_user_id'] ?? 0);
        $referralCodeUsed        = (string) ($referencePayload['referral_code'] ?? '');

        $payerSegments = array_filter([
            $payment->payer->first_name ?? null,
            $payment->payer->last_name  ?? null,
            $payment->payer->name       ?? null,
        ], fn ($s) => !empty(trim((string) $s)));
        $payerName = $payerSegments ? implode(' ', $payerSegments) : ($payment->payer->nickname ?? null);

        // For monthly: find the pending donation to get mp_preapproval_id
        $preapprovalId = null;
        if ($billingInterval === ProductCatalogService::INTERVAL_MONTHLY && $userId > 0) {
            $pending = Donation::query()
                ->where('user_id', $userId)
                ->where('product_code', $productCode)
                ->where('billing_interval', ProductCatalogService::INTERVAL_MONTHLY)
                ->whereNotNull('mp_preapproval_id')
                ->orderByDesc('id')
                ->first();
            if ($pending) {
                $preapprovalId = $pending->mp_preapproval_id;
            }
        }

        $donation = Donation::create([
            'user_id'                   => $userId ?: null,
            'amount'                    => $payment->transaction_amount,
            'currency'                  => $payment->currency_id ?? 'BRL',
            'status'                    => 'approved',
            'product_type'              => $productType,
            'product_code'              => $productCode ?: null,
            'product_name'              => $productName,
            'billing_interval'          => $billingInterval,
            'coins_value'               => $coinsValue > 0 ? $coinsValue : null,
            'mp_preapproval_id'         => $preapprovalId,
            'bytes_granted'             => $bytesGranted,
            'credits_applied'           => $creditApplied,
            'referral_code_used'        => $referralCodeUsed ?: null,
            'referral_user_id'          => $referralUserId > 0 ? $referralUserId : null,
            'referral_discount_applied' => $referralDiscountApplied,
            'referral_bonus_bytes'      => $referralBonusBytes,
            'referral_commission_amount'=> $referralCommission,
            'provider'                  => 'mercadopago',
            'transaction_id'            => $paramId,
            'payer_id'                  => $payment->payer->id ?? null,
            'payer_email'               => $payment->payer->email ?? null,
            'payer_name'                => $payerName,
            'paid_at'                   => $payment->date_approved,
            'created_at'                => isset($payment->date_created) ? Carbon::parse($payment->date_created) : now(),
        ]);

        $this->donationThankYouService->sendIfNeeded($donation);

        analytics()->track('payment_success', [
            'amount'          => $payment->transaction_amount,
            'currency'        => $payment->currency_id ?? 'BRL',
            'billing_interval'=> $billingInterval,
        ]);

        return $donation;
    }

    public function syncDonations()
    {
        if (!\Auth::user() || \Auth::user()->type !== 'super admin') {
            return redirect()->route('home')->with('error', 'Sem permissão.');
        }

        \App\Jobs\SyncMercadoPagoDonationsJob::dispatch()->onQueue('critical');

        return redirect()->back()->with('success', 'Sincronização iniciada em segundo plano.');
    }

    public function getPaymentSettings()
    {
        $this->token      = 'APP_USR-4911402614094130-021913-6e6ba1791d95fdaca24b7a938311aa37-789589475';
        $this->mode       = env('MERCADOPAGO_MODE', 'live');
        $this->is_enabled = env('MERCADOPAGO_ENABLED', 'on');
        $this->currancy   = env('CURRENCY', 'BRL');
        return;
    }

    // -------------------------------------------------------------------------
    // Checkout product resolution (one-time / annual)
    // -------------------------------------------------------------------------

    private function resolveCheckoutProduct(Request $request, string $productType, string $productCode): array
    {
        $buyer        = \Auth::user();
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
                'bytes_granted_total'        => 0,
                'referral_code_used'         => $referral['referral_code_used'] ?? null,
                'referral_user_id'           => (int) ($referral['referral_user_id'] ?? 0),
                'referral_discount_applied'  => $discount,
                'referral_bonus_bytes'       => 0,
                'referral_commission_amount' => (float) ($referral['referral_commission_amount'] ?? 0),
            ];
        }

        $product = $this->productCatalogService->find($productType, $productCode);
        if (!$product) {
            return ['ok' => false, 'message' => 'Produto inválido.'];
        }

        $base   = (float) ($product['price'] ?? 0);
        $credit = 0.0;

        if ($productType === ProductCatalogService::TYPE_PLAN && \Auth::check()) {
            $user       = \Auth::user();
            $activePlan = strtolower((string) ($user->subscription_plan_code ?? ''));
            $hasActivePlan = $activePlan !== ''
                && !empty($user->plan_expire_date)
                && \Illuminate\Support\Carbon::parse($user->plan_expire_date)->endOfDay()->isFuture();

            if ($hasActivePlan && $this->isPlanDowngrade($activePlan, $productCode)) {
                return ['ok' => false, 'message' => 'Downgrade não está disponível enquanto há plano ativo.'];
            }

            $isUpgrade = $hasActivePlan && $this->isPlanUpgrade($activePlan, $productCode);

            if (!$hasActivePlan || $activePlan === $productCode || $isUpgrade) {
                $credit = $this->resolveDonationCredit((int) \Auth::id(), $isUpgrade);
                $credit = min($credit, $base);
            }
        }

        $baseBytes          = (int) ($product['bytes'] ?? 0);
        $referral           = $this->referralBenefitService->evaluateCheckout($buyer, $referralCode, $base, $baseBytes);
        $referralDiscount   = min(max(0, (float) ($referral['referral_discount_applied'] ?? 0)), max(0, $base - $credit));
        $referralBonusBytes = max(0, (int) ($referral['referral_bonus_bytes'] ?? 0));

        return [
            'ok'                         => true,
            'product_name'               => sprintf(
                '%s NPShop',
                $productType === ProductCatalogService::TYPE_PLAN ? "Plano anual {$product['name']}" : "Pacote de dados {$product['name']}"
            ),
            'base_amount'                => $base,
            'charge_amount'              => max(0, round($base - $credit - $referralDiscount, 2)),
            'credit_applied'             => round($credit, 2),
            'bytes_granted_total'        => $baseBytes + $referralBonusBytes,
            'referral_code_used'         => $referral['referral_code_used'] ?? null,
            'referral_user_id'           => (int) ($referral['referral_user_id'] ?? 0),
            'referral_discount_applied'  => round($referralDiscount, 2),
            'referral_bonus_bytes'       => $referralBonusBytes,
            'referral_commission_amount' => (float) ($referral['referral_commission_amount'] ?? 0),
        ];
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

        $commissionBalance = (float) \App\Models\User::query()
            ->whereKey($userId)
            ->value('referral_commission_balance');

        return round($directCredit + max(0, $commissionBalance), 2);
    }

    private function isPlanUpgrade(string $currentPlanCode, string $targetPlanCode): bool
    {
        $plans        = (array) config('npshop_products.annual_plans', []);
        $currentPrice = (float) (($plans[$currentPlanCode]['price'] ?? 0));
        $targetPrice  = (float) (($plans[$targetPlanCode]['price'] ?? 0));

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
