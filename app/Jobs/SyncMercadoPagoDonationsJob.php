<?php

namespace App\Jobs;

use App\Models\Donation;
use App\Models\User;
use App\Services\Billing\ProductCatalogService;
use App\Services\Billing\SubscriptionBenefitService;
use App\Services\DonationThankYouService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SyncMercadoPagoDonationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;
    public int $tries = 2;
    private const DEFAULT_MAX_PAGES_PER_RUN = 10;
    private const CURL_CONNECT_TIMEOUT_SECONDS = 5;
    private const CURL_TIMEOUT_SECONDS = 15;

    private ?Carbon $rangeStart;
    private ?Carbon $rangeEnd;
    private int $limit;
    private int $maxPages;

    public function __construct(Carbon $rangeStart = null, Carbon $rangeEnd = null, int $limit = 100, ?int $maxPages = null)
    {
        $this->onQueue('critical');
        $this->rangeStart = $rangeStart;
        $this->rangeEnd = $rangeEnd;
        $this->limit = max(1, min(1000, $limit));
        $this->maxPages = max(1, min(200, (int)($maxPages ?? self::DEFAULT_MAX_PAGES_PER_RUN)));
    }

    public function middleware(): array
    {
        return [
            // Nunca permitir fila acumulada desse job: enquanto um roda, os próximos são descartados.
            (new WithoutOverlapping('sync-mercadopago-donations'))
                ->dontRelease()
                ->expireAfter(900),
        ];
    }

    public function handle()
    {
        $donationThankYouService = app(DonationThankYouService::class);
        $productCatalogService = app(ProductCatalogService::class);
        $subscriptionBenefitService = app(SubscriptionBenefitService::class);
        $rangeStart = $this->rangeStart ? $this->rangeStart->copy() : Carbon::now()->startOfMonth();
        $rangeEnd = $this->rangeEnd ? $this->rangeEnd->copy() : Carbon::now();
        $rangeStart->startOfDay();
        $rangeEnd->endOfDay();

        $formattedStart = $rangeStart->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s.v\Z');
        $formattedEnd = $rangeEnd->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s.v\Z');

        Log::debug("[SyncMercadoPagoDonationsJob] Start range {$formattedStart} -> {$formattedEnd} (limit {$this->limit}, max pages {$this->maxPages})");

        try {
            $token = trim((string) config('services.mercadopago.access_token', ''));
            if (!$token) {
                Log::warning('[SyncMercadoPagoDonationsJob] No access token found.');
                return;
            }

            $url = "https://api.mercadopago.com/v1/payments/search";
            $offset = 0;
            $page = 0;
            $createdCount = 0;
            $updatedCount = 0;
            $placeholderUsersCreated = 0;
            $total = null;

            do {
                $page++;
                if ($page > $this->maxPages) {
                    Log::warning('[SyncMercadoPagoDonationsJob] Reached max pages per run; stopping to avoid long-running execution.', [
                        'max_pages' => $this->maxPages,
                        'offset' => $offset,
                        'limit' => $this->limit,
                        'range_start' => $formattedStart,
                        'range_end' => $formattedEnd,
                    ]);
                    break;
                }

                $queryParams = http_build_query([
                    "status" => "approved",
                    "sort" => "date_created",
                    "criteria" => "desc",
                    "limit" => $this->limit,
                    "offset" => $offset,
                    "range" => "date_created",
                    "begin_date" => $formattedStart,
                    "end_date" => $formattedEnd
                ]);

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url . "?" . $queryParams);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CURL_CONNECT_TIMEOUT_SECONDS);
                curl_setopt($ch, CURLOPT_TIMEOUT, self::CURL_TIMEOUT_SECONDS);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    "Authorization: Bearer " . $token,
                    "Content-Type: application/json"
                ]);

                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlError = curl_error($ch);
                curl_close($ch);

                if ($httpCode !== 200 || !$response) {
                    Log::error("[SyncMercadoPagoDonationsJob] API Error (HTTP $httpCode): " . substr($response ?? '', 0, 100), [
                        'offset' => $offset,
                        'limit' => $this->limit,
                        'page' => $page,
                        'curl_error' => $curlError,
                    ]);
                    break;
                }

                $data = json_decode($response, true);
                if (!isset($data['results']) || !is_array($data['results'])) {
                    Log::info('[SyncMercadoPagoDonationsJob] No results or bad format.');
                    break;
                }

                $paging = $data['paging'] ?? [];
                $total = $paging['total'] ?? $total;
                $payments = $data['results'];

                foreach ($payments as $payment) {
                    $paymentId = $payment['id'] ?? null;
                    if (!$paymentId) {
                        continue;
                    }

                    // Extrai Items para ver se é compra do NPShop
                    $items = $payment['additional_info']['items'] ?? [];
                    $isNpshopItem = false;
                    foreach ($items as $item) {
                        $title = mb_strtolower($item['title'] ?? '');
                        $desc = mb_strtolower($item['description'] ?? '');
                        if (
                            str_contains($title, 'doação') || str_contains($title, 'doacao')
                            || str_contains($title, 'plano') || str_contains($title, 'pacote')
                            || str_contains($title, 'npshop')
                            || str_contains($desc, 'doação') || str_contains($desc, 'doacao')
                            || str_contains($desc, 'plano') || str_contains($desc, 'pacote')
                            || str_contains($desc, 'npshop')
                        ) {
                            $isNpshopItem = true;
                            break;
                        }
                    }

                    $description = mb_strtolower($payment['description'] ?? '');
                    $externalRef = $payment['external_reference'] ?? '';

                    // Filtro de Segurança: Importar apenas se for do NPShop ou tiver ref do site
                    $isNpshopPayment = false;
                    
                    // 1. Pela descrição do pagamento ou dos ITENS (Importante: MercadoPago às vezes coloca 'Venda' na descrição principal)
                    if (
                        $isNpshopItem
                        || str_contains($description, 'doação')
                        || str_contains($description, 'doacao')
                        || str_contains($description, 'plano')
                        || str_contains($description, 'pacote')
                        || str_contains($description, 'npshop')
                    ) {
                        $isNpshopPayment = true;
                    }
                    
                    // 2. Pela referência (Checkout transparente do site: user_ID_TIMESTAMP)
                    if (str_starts_with($externalRef, 'user_')) {
                        $isNpshopPayment = true;
                    }

                    if (!$isNpshopPayment) {
                        // Ignora compras pessoais
                        continue;
                    }

                    $userId = null;
                    // Formato esperado: user_15895_1770898883
                    if (preg_match('/user_(\d+)/', $externalRef, $match)) {
                        $userId = (int)$match[1];
                    } elseif (is_numeric($externalRef) && $externalRef > 0 && $externalRef < 1000000 && $isNpshopPayment) {
                        $userId = (int)$externalRef;
                    }

                    // Dados do Payer
                    $payer = $payment['payer'] ?? [];
                    $payerNameParts = array_filter([
                        $payer['first_name'] ?? null,
                        $payer['last_name'] ?? null
                    ]);
                    $payerName = implode(' ', $payerNameParts);
                    if (empty($payerName)) {
                        $payerName = $payer['nickname'] ?? $payer['email'] ?? 'Unknown';
                    }

                    $payerEmail = $payer['email'] ?? null;
                    $payerId = $payer['id'] ?? null;
                    $amount = (float)($payment['transaction_amount'] ?? 0);
                    $status = $payment['status'] ?? 'approved';
                    $createdAt = isset($payment['date_created']) ? Carbon::parse($payment['date_created']) : now();
                    $paidAt = isset($payment['date_approved']) ? Carbon::parse($payment['date_approved']) : null;

                    [$userId, $placeholderCreated] = $this->resolveDonationUser($userId, $payerEmail, $payerName, (string) $paymentId);
                    if ($placeholderCreated) {
                        $placeholderUsersCreated++;
                    }

                    $referencePayload = $productCatalogService->parseExternalReference((string) $externalRef);
                    $productType     = $referencePayload['type'] ?: ProductCatalogService::TYPE_DONATION;
                    $productCode     = (string) ($referencePayload['code'] ?? '');
                    $billingInterval = (string) ($referencePayload['billing_interval'] ?? ProductCatalogService::INTERVAL_ANNUAL);
                    if ($productType === ProductCatalogService::TYPE_DONATION && $productCode === '') {
                        $inferredProduct = $productCatalogService->inferProductFromAmount($amount);
                        if ($inferredProduct) {
                            $productType = $inferredProduct['type'];
                            $productCode = $inferredProduct['code'];
                        }
                    }
                    $product = $productCatalogService->find($productType, $productCode, $billingInterval);
                    $productName = $product['name'] ?? ($productType === ProductCatalogService::TYPE_DONATION ? 'Doação ao Servidor' : 'Produto NPShop');
                    $referralBonusBytes = (int) ($referencePayload['referral_bonus_bytes'] ?? 0);
                    $bytesGranted = (int) ($product['bytes'] ?? 0) + max(0, $referralBonusBytes);
                    $creditApplied = ((int) ($referencePayload['credit_cents'] ?? 0)) / 100;
                    $referralDiscountApplied = ((int) ($referencePayload['referral_discount_cents'] ?? 0)) / 100;
                    $referralCommissionAmount = ((int) ($referencePayload['referral_commission_cents'] ?? 0)) / 100;
                    $referralUserId = (int) ($referencePayload['referral_user_id'] ?? 0);
                    $referralCodeUsed = (string) ($referencePayload['referral_code'] ?? '');

                    // Verifica se já existe
                    $donation = Donation::where('transaction_id', $paymentId)->first();

                    if ($donation) {
                        // BACKFILL: Atualiza se tiver dados faltando ou status diferente, ou user_id zero/null
                        $needsUpdate = false;
                        
                        if (!$donation->user_id && $userId) {
                            $donation->user_id = $userId;
                            $needsUpdate = true;
                        }
                        if (empty($donation->payer_email) && $payerEmail) {
                            $donation->payer_email = $payerEmail;
                            $needsUpdate = true;
                        }
                        if (empty($donation->payer_name) && $payerName) {
                            $donation->payer_name = $payerName;
                            $needsUpdate = true;
                        }
                        if (empty($donation->payer_id) && $payerId) {
                            $donation->payer_id = $payerId;
                            $needsUpdate = true;
                        }
                        if ($donation->status !== $status) {
                            $donation->status = $status;
                            $needsUpdate = true;
                        }
                        if (($donation->product_type ?? ProductCatalogService::TYPE_DONATION) !== $productType) {
                            $donation->product_type = $productType;
                            $needsUpdate = true;
                        }
                        $currentProductCode = trim((string) ($donation->product_code ?? ''));
                        $incomingProductCode = trim((string) ($productCode ?? ''));
                        if ($currentProductCode !== $incomingProductCode) {
                            $donation->product_code = $incomingProductCode !== '' ? $incomingProductCode : null;
                            $needsUpdate = true;
                        }
                        if (($donation->product_name ?? '') !== $productName) {
                            $donation->product_name = $productName;
                            $needsUpdate = true;
                        }
                        if ((int) ($donation->bytes_granted ?? 0) !== $bytesGranted) {
                            $donation->bytes_granted = $bytesGranted;
                            $needsUpdate = true;
                        }
                        $shouldReapplyBenefits = false;
                        if (
                            $donation->benefits_applied_at !== null
                            && (
                                (($donation->getOriginal('product_type') ?? ProductCatalogService::TYPE_DONATION) !== $productType)
                                || ((string) ($donation->getOriginal('product_code') ?? '') !== ($productCode ?: ''))
                                || ((int) ($donation->getOriginal('bytes_granted') ?? 0) !== $bytesGranted)
                            )
                        ) {
                            $donation->benefits_applied_at = null;
                            $donation->benefits_apply_error = null;
                            $needsUpdate = true;
                            $shouldReapplyBenefits = true;
                        }
                        if ((float) ($donation->credits_applied ?? 0) !== (float) $creditApplied) {
                            $donation->credits_applied = $creditApplied;
                            $needsUpdate = true;
                        }
                        if (($donation->referral_code_used ?? null) !== ($referralCodeUsed ?: null)) {
                            $donation->referral_code_used = $referralCodeUsed ?: null;
                            $needsUpdate = true;
                        }
                        if ((int) ($donation->referral_user_id ?? 0) !== $referralUserId) {
                            $donation->referral_user_id = $referralUserId > 0 ? $referralUserId : null;
                            $needsUpdate = true;
                        }
                        if ((float) ($donation->referral_discount_applied ?? 0) !== (float) $referralDiscountApplied) {
                            $donation->referral_discount_applied = $referralDiscountApplied;
                            $needsUpdate = true;
                        }
                        if ((int) ($donation->referral_bonus_bytes ?? 0) !== $referralBonusBytes) {
                            $donation->referral_bonus_bytes = $referralBonusBytes;
                            $needsUpdate = true;
                        }
                        if ((float) ($donation->referral_commission_amount ?? 0) !== (float) $referralCommissionAmount) {
                            $donation->referral_commission_amount = $referralCommissionAmount;
                            $needsUpdate = true;
                        }
                        if (empty($donation->paid_at) && $paidAt) {
                            $donation->paid_at = $paidAt;
                            $needsUpdate = true;
                        }

                        if ($needsUpdate) {
                            $donation->save();
                            $updatedCount++;
                            Log::info("[SyncMercadoPagoDonationsJob] Updated donation {$paymentId}");
                            if ($shouldReapplyBenefits && strtolower((string) $donation->status) === 'approved' && !empty($donation->paid_at)) {
                                $subscriptionBenefitService->applyApprovedDonation($donation->fresh());
                            }
                        }

                        $donationThankYouService->sendIfNeeded($donation);
                    } else {
                        // Cria novo
                        $donation = Donation::create([
                            'user_id'                    => $userId,
                            'amount'                     => $amount,
                            'currency'                   => $payment['currency_id'] ?? 'BRL',
                            'status'                     => $status,
                            'product_type'               => $productType,
                            'product_code'               => $productCode ?: null,
                            'product_name'               => $productName,
                            'billing_interval'           => $billingInterval,
                            'bytes_granted'              => $bytesGranted,
                            'credits_applied'            => $creditApplied,
                            'referral_code_used'         => $referralCodeUsed ?: null,
                            'referral_user_id'           => $referralUserId > 0 ? $referralUserId : null,
                            'referral_discount_applied'  => $referralDiscountApplied,
                            'referral_bonus_bytes'       => $referralBonusBytes,
                            'referral_commission_amount' => $referralCommissionAmount,
                            'provider'                   => 'mercadopago',
                            'transaction_id'             => $paymentId,
                            'payer_id'                   => $payerId,
                            'payer_email'                => $payerEmail,
                            'payer_name'                 => substr($payerName, 0, 255),
                            'created_at'                 => $createdAt,
                            'paid_at'                    => $paidAt,
                        ]);
                        $donationThankYouService->sendIfNeeded($donation);
                        if (round($amount, 2) === 49.90) {
                            telemetry()->trackPlanConversion('annual_49_90');
                        }
                        $createdCount++;
                    }
                }

                $offset += $this->limit;
                $continue = (isset($total) && $offset < $total) || count($payments) === $this->limit;
            } while ($continue);

            if (($createdCount + $updatedCount) > 0) {
                Cache::forget('donations_total_month');
            }

            $summary = "[SyncMercadoPagoDonationsJob] Synced donations between {$formattedStart} and {$formattedEnd}. Created: {$createdCount}, Updated: {$updatedCount}, Placeholder users: {$placeholderUsersCreated}.";
            if (($createdCount + $updatedCount + $placeholderUsersCreated) > 0) {
                Log::info($summary);
            } else {
                Log::debug($summary);
            }
        } catch (\Exception $e) {
            Log::error('[SyncMercadoPagoDonationsJob] Exception: ' . $e->getMessage());
        }
    }

    private function resolveDonationUser(?int $userId, ?string $payerEmail, string $payerName, string $paymentId): array
    {
        $userId = (int) ($userId ?? 0);
        $payerEmail = trim((string) ($payerEmail ?? ''));

        if ($userId > 0 && User::query()->whereKey($userId)->exists()) {
            return [$userId, false];
        }

        if (!filter_var($payerEmail, FILTER_VALIDATE_EMAIL)) {
            return [$userId > 0 ? $userId : null, false];
        }

        $existingByEmail = User::query()->where('email', $payerEmail)->first();
        if ($existingByEmail) {
            if ($userId > 0 && (int) $existingByEmail->id !== $userId) {
                Log::warning('[SyncMercadoPagoDonationsJob] Missing user_id mapped to existing email owner.', [
                    'payment_id' => $paymentId,
                    'missing_user_id' => $userId,
                    'resolved_user_id' => (int) $existingByEmail->id,
                    'email' => $payerEmail,
                ]);
            }

            return [(int) $existingByEmail->id, false];
        }

        if ($userId <= 0) {
            return [null, false];
        }

        $user = new User();
        $user->id = $userId;
        $user->username = $this->makePlaceholderUsername($userId, $payerEmail);
        $user->name = $this->makePlaceholderName($payerName, $userId);
        $user->email = $payerEmail;
        $user->password = Hash::make(Str::random(40));
        $user->type = 'padrao';
        $user->is_active = 1;
        $user->email_verified_at = now();
        $user->save();

        Log::warning('[SyncMercadoPagoDonationsJob] Placeholder user created from donation sync.', [
            'payment_id' => $paymentId,
            'user_id' => $userId,
            'email' => $payerEmail,
        ]);

        return [$userId, true];
    }

    private function makePlaceholderUsername(int $userId, string $payerEmail): string
    {
        $base = Str::lower((string) Str::of(strtok($payerEmail, '@') ?: 'recuperado')
            ->ascii()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->substr(0, 18));

        if ($base === '') {
            $base = 'recuperado';
        }

        $candidate = substr($base . $userId, 0, 32);

        while (User::query()->where('username', $candidate)->exists()) {
            $candidate = substr($base, 0, 20) . Str::lower(Str::random(6));
        }

        return $candidate;
    }

    private function makePlaceholderName(string $payerName, int $userId): string
    {
        $payerName = trim($payerName);

        if ($payerName !== '' && strcasecmp($payerName, 'Unknown') !== 0) {
            return Str::limit($payerName, 191, '');
        }

        return "Usuario recuperado {$userId}";
    }
}
