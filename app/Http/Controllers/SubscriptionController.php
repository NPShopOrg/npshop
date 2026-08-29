<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Stripe\Stripe;

/**
 * Cancelamento self-service de assinatura recorrente.
 *
 * Modelo: o acesso premium é decidido SÓ por users.plan_expire_date
 * (User::hasActiveSubscriptionPremiumAccess). Cancelar = parar a RENOVAÇÃO no
 * provider (Stripe cancel_at_period_end / Mercado Pago preapproval->cancelled) e
 * NÃO tocar em plan_expire_date. Resultado: a assinatura continua ativa até o
 * vencimento e não renova (sem reembolso). Os webhooks já não revogam acesso ao
 * receber o cancelamento do provider.
 */
class SubscriptionController extends Controller
{
    /**
     * A assinatura recorrente mais recente do usuário (mensal + id de gateway).
     * $onlyLive=true filtra as que ainda não foram canceladas.
     */
    public static function recurringDonation(User $user, bool $onlyLive = false): ?Donation
    {
        $q = Donation::query()
            ->where('user_id', $user->id)
            ->where('billing_interval', 'monthly')
            ->where(function ($q) {
                $q->whereNotNull('stripe_subscription_id')->orWhereNotNull('mp_preapproval_id');
            });

        if ($onlyLive) {
            $q->whereNull('renewal_canceled_at');
        }

        return $q->orderByDesc('created_at')->first();
    }

    /** POST /account/subscription/cancel — o próprio dono cancela a renovação. */
    public function cancel(Request $request)
    {
        $user = Auth::user();
        $donation = self::recurringDonation($user, onlyLive: true);

        if (!$donation) {
            return redirect()->route('profile')
                ->with('error', 'Nenhuma assinatura recorrente ativa encontrada.');
        }

        // Segurança: opera só sobre uma doação do próprio usuário autenticado.
        if ((int) $donation->user_id !== (int) $user->id) {
            abort(403);
        }

        try {
            $provider = strtolower((string) $donation->provider);

            if ($donation->stripe_subscription_id && ($provider === 'stripe' || $provider === '')) {
                $secret = (string) config('services.stripe.secret', '');
                if ($secret === '') {
                    throw new \RuntimeException('Stripe indisponível no momento.');
                }
                Stripe::setApiKey($secret);
                // ID guardado como "stripe-sub-<id>" — normaliza para o id cru do provider.
                $subId = preg_replace('/^stripe-sub-/', '', (string) $donation->stripe_subscription_id);
                \Stripe\Subscription::update($subId, ['cancel_at_period_end' => true]);
            } elseif ($donation->mp_preapproval_id) {
                $token = (string) config('services.mercadopago.access_token', '');
                if ($token === '') {
                    throw new \RuntimeException('Mercado Pago indisponível no momento.');
                }
                $resp = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                ])->put('https://api.mercadopago.com/preapproval/' . $donation->mp_preapproval_id, [
                    'status' => 'cancelled',
                ]);
                if (!$resp->successful()) {
                    throw new \RuntimeException('Mercado Pago recusou o cancelamento (HTTP ' . $resp->status() . ').');
                }
            } else {
                throw new \RuntimeException('Assinatura sem identificador de gateway.');
            }
        } catch (\Throwable $e) {
            Log::error('SubscriptionController::cancel falhou', [
                'user'     => $user->id,
                'donation' => $donation->id,
                'provider' => $donation->provider,
                'error'    => $e->getMessage(),
            ]);
            return redirect()->route('profile')
                ->with('error', 'Não foi possível cancelar a renovação agora. Tente novamente em instantes ou fale com o suporte.');
        }

        // NÃO alterar plan_expire_date: o acesso segue até vencer. Só marca a renovação como cancelada.
        $donation->renewal_canceled_at = now();
        $donation->save();

        $ate = $user->plan_expire_date
            ? \Carbon\Carbon::parse($user->plan_expire_date)->format('d/m/Y')
            : null;

        return redirect()->route('profile')->with('success',
            'Renovação cancelada. Sua assinatura continua ativa' . ($ate ? " até {$ate}" : ' até o vencimento') . '.');
    }
}
