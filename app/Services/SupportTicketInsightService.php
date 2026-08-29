<?php

namespace App\Services;

use App\Models\Donation;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Billing\ProductCatalogService;
use Illuminate\Support\Collection;

class SupportTicketInsightService
{
    public function __construct(
        private readonly ProductCatalogService $productCatalogService,
    ) {
    }

    public function resolve(SupportTicket $ticket): array
    {
        $text = $this->ticketText($ticket);
        $lines = preg_split('/\R/u', $text) ?: [];
        $manualDonationMeta = (array) data_get($ticket->meta, 'manual_links.confirmed_donation', []);

        $signals = [
            'emails' => $this->extractTaggedEmails($lines)->values()->all(),
            'device_ids' => $this->extractTaggedValues($lines, ['device_id', 'device id'])->values()->all(),
            'serials' => $this->extractTaggedValues($lines, ['serial'])->values()->all(),
            'transaction_ids' => $this->extractTransactionTokens($lines)->values()->all(),
            'external_references' => $this->extractExternalReferences($text)->values()->all(),
            'explicit_user_ids' => $this->extractExplicitUserIds($lines)->values()->all(),
        ];

        $confirmedDonation = $this->resolveManualDonation($manualDonationMeta);
        $confirmedDonationInsight = null;
        $resolvedUser = null;

        if ($confirmedDonation) {
            $referenceHints = collect($signals['external_references'] ?? [])
                ->filter(function (array $reference) use ($confirmedDonation) {
                    $baseAmount = (float) ($reference['base_amount'] ?? 0);

                    return abs($baseAmount - (float) $confirmedDonation->amount) < 0.01;
                })
                ->values();

            $resolvedUser = $confirmedDonation->user;
            $resolvedSource = $resolvedUser
                ? 'user_id já gravado na doação confirmada'
                : null;

            if (!$resolvedUser && $referenceHints->isNotEmpty()) {
                $hintUserId = (int) ($referenceHints->first()['user_id'] ?? 0);
                if ($hintUserId > 0) {
                    $resolvedUser = \App\Models\User::query()->find($hintUserId);
                    $resolvedSource = $resolvedUser
                        ? 'user_id extraído do external_reference enviado pelo cliente'
                        : null;
                }
            }

            $confirmedDonationInsight = [
                'donation' => $confirmedDonation,
                'confirmed_by_admin_id' => (int) ($manualDonationMeta['confirmed_by_admin_id'] ?? 0),
                'confirmed_at' => $manualDonationMeta['confirmed_at'] ?? null,
                'identifier' => (string) ($manualDonationMeta['identifier'] ?? ''),
                'resolved_user' => $resolvedUser,
                'resolved_source' => $resolvedSource,
                'reference_hints' => $referenceHints->all(),
            ];
        }

        return [
            'signals' => $signals,
            'confirmed_donation' => $confirmedDonationInsight,
            'resolved_user' => $resolvedUser,
            'requires_manual_confirmation' => true,
        ];
    }

    public function resolveUserIdForConfirmedDonation(SupportTicket $ticket, Donation $donation): ?int
    {
        if ((int) ($donation->user_id ?? 0) > 0 && User::query()->whereKey((int) $donation->user_id)->exists()) {
            return (int) $donation->user_id;
        }

        $payerEmail = mb_strtolower(trim((string) ($donation->payer_email ?? '')));
        if ($payerEmail !== '') {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$payerEmail])->first();
            if ($user) {
                return (int) $user->id;
            }
        }

        $references = $this->extractExternalReferences($this->ticketText($ticket))
            ->filter(function (array $reference) use ($donation) {
                return abs((float) ($reference['base_amount'] ?? 0) - (float) $donation->amount) < 0.01;
            })
            ->pluck('user_id')
            ->filter(fn ($value) => (int) $value > 0)
            ->map(fn ($value) => (int) $value)
            ->unique()
            ->values();

        if ($references->count() === 1) {
            $userId = (int) $references->first();

            return User::query()->whereKey($userId)->exists() ? $userId : null;
        }

        return null;
    }

    private function resolveManualDonation(array $manualDonationMeta): ?Donation
    {
        $donationId = (int) ($manualDonationMeta['donation_id'] ?? 0);
        $identifier = trim((string) ($manualDonationMeta['identifier'] ?? ''));

        if ($donationId > 0) {
            return Donation::query()->with('user')->find($donationId);
        }

        if ($identifier === '') {
            return null;
        }

        return Donation::query()
            ->with('user')
            ->where('transaction_id', $identifier)
            ->orWhere('payer_id', $identifier)
            ->first();
    }

    private function ticketText(SupportTicket $ticket): string
    {
        return collect([(string) $ticket->subject])
            ->merge($ticket->messages->pluck('body'))
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value) => trim((string) $value))
            ->implode("\n\n");
    }

    private function extractExplicitUserIds(array $lines): Collection
    {
        $matches = collect();

        foreach ($lines as $line) {
            $normalized = mb_strtolower(trim((string) $line));
            if ($normalized === '' || (!str_contains($normalized, 'user id') && !str_contains($normalized, 'user_id') && !str_contains($normalized, 'id da pasta'))) {
                continue;
            }

            $value = $this->extractFieldValue($line);
            if ($value === null) {
                continue;
            }

            preg_match_all('/\b\d{1,10}\b/', $value, $ids);
            $matches = $matches->merge($ids[0] ?? []);
        }

        return $matches->map(fn ($value) => (int) $value)->unique()->values();
    }

    private function extractTaggedEmails(array $lines): Collection
    {
        $matches = collect();

        foreach ($lines as $line) {
            $normalized = mb_strtolower(trim((string) $line));
            if ($normalized === '' || (!str_contains($normalized, 'e-mail') && !str_contains($normalized, 'email') && !str_contains($normalized, 'login'))) {
                continue;
            }

            $value = $this->extractFieldValue($line);
            if ($value === null) {
                continue;
            }

            preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $value, $emails);
            $matches = $matches->merge($emails[0] ?? []);
        }

        return $matches
            ->map(fn ($value) => mb_strtolower(trim((string) $value)))
            ->filter()
            ->unique()
            ->values();
    }

    private function extractTaggedValues(array $lines, array $labels): Collection
    {
        $matches = collect();

        foreach ($lines as $line) {
            $normalized = mb_strtolower(trim((string) $line));
            if ($normalized === '') {
                continue;
            }

            $shouldRead = false;
            foreach ($labels as $label) {
                if (str_contains($normalized, $label)) {
                    $shouldRead = true;
                    break;
                }
            }

            if (!$shouldRead) {
                continue;
            }

            $value = $this->extractFieldValue($line);
            if ($value === null) {
                continue;
            }

            preg_match_all('/[A-Za-z0-9._\-\/]+/', $value, $values);
            $matches = $matches->merge($values[0] ?? []);
        }

        return $matches
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->unique()
            ->values();
    }

    private function extractTransactionTokens(array $lines): Collection
    {
        $matches = collect();

        foreach ($lines as $line) {
            $normalized = mb_strtolower(trim((string) $line));
            if ($normalized === '') {
                continue;
            }

            if (
                !str_contains($normalized, 'transa')
                && !str_contains($normalized, 'pagamento')
                && !str_contains($normalized, 'payment')
                && !str_contains($normalized, 'mercado pago')
                && !str_contains($normalized, 'mercadopago')
                && !str_contains($normalized, 'código')
                && !str_contains($normalized, 'codigo')
            ) {
                continue;
            }

            $value = $this->extractFieldValue($line) ?? $line;
            preg_match_all('/\b(?:[A-Z][A-Z0-9]{10,}|\d{9,})\b/i', $value, $tokens);
            $matches = $matches->merge($tokens[0] ?? []);
        }

        return $matches
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->unique()
            ->values();
    }

    private function extractExternalReferences(string $text): Collection
    {
        preg_match_all(
            '/user_\d+_type_[a-z]+_code_[a-z0-9_]+_base_\d+_credit_\d+_ref_[a-z0-9]+_refuid_\d+_refd_\d+_refb_\d+_refc_\d+_t_\d+/i',
            $text,
            $matches
        );

        return collect($matches[0] ?? [])
            ->map(function ($reference) {
                $parsed = $this->productCatalogService->parseExternalReference((string) $reference);

                return [
                    'reference' => (string) $reference,
                    'user_id' => (int) ($parsed['user_id'] ?? 0),
                    'type' => (string) ($parsed['type'] ?? ProductCatalogService::TYPE_DONATION),
                    'code' => $parsed['code'] ?? null,
                    'base_amount' => ((int) ($parsed['base_cents'] ?? 0)) / 100,
                    'credit_amount' => ((int) ($parsed['credit_cents'] ?? 0)) / 100,
                    'referral_code' => $parsed['referral_code'] ?? null,
                ];
            })
            ->unique('reference')
            ->values();
    }

    private function extractFieldValue(string $line): ?string
    {
        $pos = mb_strrpos($line, ':');
        if ($pos === false) {
            return null;
        }

        $value = trim((string) mb_substr($line, $pos + 1));

        return $value !== '' ? $value : null;
    }
}
