<?php

namespace App\Services;

use App\Models\ConsoleProfileLink;
use App\Models\Profile;
use App\Models\ProfileLinkCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fluxo de vínculo de PERFIL estilo Nintendo (código + QR), espelho do DeviceCode.
 *
 *   start()   -> console/HB pede vínculo de um perfil; recebe user_code (XXXX-YYYY) + QR.
 *   poll()    -> console consulta o status; ao aprovar recebe naid/nsa.
 *   approve() -> user logado no portal da comunidade aprova -> perfil vinculado + conta Nintendo cunhada.
 *
 * NÃO toca o online/auth.js (MITM) nesta fase — a identidade cunhada aqui já fica pronta
 * para o MITM consumir por perfil numa etapa futura.
 */
class ProfileLinkService
{
    public const TTL_SECONDS = 900; // 15 min
    public const INTERVAL_SECONDS = 5;

    public function __construct(private NintendoAccountService $accounts)
    {
    }

    /**
     * Inicia (ou reaproveita) um vínculo de perfil para (device, account_uid).
     *
     * @return array{status:string,user_code?:string,link_code?:string,verification_uri?:string,
     *               qr_url?:string,expires_in?:int,interval?:int,already_linked?:bool,profile_id?:int}
     */
    public function start(string $deviceId, string $accountUid, ?string $nickname = null): array
    {
        $deviceId = $this->accounts->normalizeDeviceId($deviceId);
        $accountUid = Profile::normalizeUid($accountUid);

        if ($deviceId === null || $accountUid === null) {
            return ['status' => 'invalid_request'];
        }

        return DB::transaction(function () use ($deviceId, $accountUid, $nickname) {
            $profile = Profile::where('account_uid', $accountUid)->lockForUpdate()->first();

            // Perfil já vinculado a um user -> nada a fazer, só sinaliza.
            if ($profile && $profile->isLinked()) {
                $this->touchConsoleLink($profile, $deviceId);
                $acct = $profile->nintendoAccount;
                return [
                    'status' => 'already_linked',
                    'already_linked' => true,
                    'profile_id' => $profile->id,
                    'naid' => $acct?->naid,
                    'nsa' => $acct?->nsa,
                ];
            }

            if (!$profile) {
                $profile = Profile::create([
                    'account_uid' => $accountUid,
                    'device_id' => $deviceId,
                    'nickname' => $nickname,
                    'status' => Profile::STATUS_PENDING,
                    'last_seen_at' => now(),
                ]);
            } else {
                $profile->device_id = $deviceId;
                if ($nickname) {
                    $profile->nickname = $nickname;
                }
                $profile->status = Profile::STATUS_PENDING;
                $profile->last_seen_at = now();
                $profile->save();
            }

            $this->touchConsoleLink($profile, $deviceId);

            // Reaproveita um código pendente ainda válido, senão emite novo.
            $code = ProfileLinkCode::where('profile_id', $profile->id)
                ->where('status', ProfileLinkCode::STATUS_PENDING)
                ->where('expires_at', '>', now())
                ->latest('id')->first();

            if (!$code) {
                $code = ProfileLinkCode::create([
                    'profile_id' => $profile->id,
                    'device_id' => $deviceId,
                    'account_uid' => $accountUid,
                    'nickname' => $nickname ?: $profile->nickname,
                    'link_code' => 'plc_' . Str::random(48),
                    'user_code' => $this->makeUserCode(),
                    'status' => ProfileLinkCode::STATUS_PENDING,
                    'interval_sec' => self::INTERVAL_SECONDS,
                    'expires_at' => now()->addSeconds(self::TTL_SECONDS),
                ]);
            }

            return [
                'status' => 'pending',
                'user_code' => $code->user_code,
                'link_code' => $code->link_code,
                'verification_uri' => url('/perfil/vincular'),
                'verification_uri_complete' => url('/perfil/vincular?code=' . $code->user_code),
                'qr_url' => url('/api/auth/profile/qrcode/' . urlencode($code->user_code)),
                'expires_in' => self::TTL_SECONDS,
                'interval' => self::INTERVAL_SECONDS,
                'profile_id' => $profile->id,
            ];
        });
    }

    /**
     * Polling do console. Estados: authorization_pending / access_denied / expired_token /
     * invalid_grant / approved (+ naid/nsa).
     *
     * @return array{status:string,code?:int,naid?:string,nsa?:string,profile_id?:int}
     */
    public function poll(string $linkCode, ?string $deviceId = null): array
    {
        $code = ProfileLinkCode::where('link_code', $linkCode)->first();
        if (!$code) {
            return ['status' => 'invalid_grant', 'code' => 400];
        }

        if ($code->status === ProfileLinkCode::STATUS_DENIED) {
            return ['status' => 'access_denied', 'code' => 403];
        }

        if ($code->status === ProfileLinkCode::STATUS_APPROVED) {
            $profile = $code->profile;
            $acct = $profile?->nintendoAccount;
            return [
                'status' => 'approved',
                'code' => 200,
                'profile_id' => $profile?->id,
                'user_id' => $profile?->user_id,
                'naid' => $acct?->naid,
                'nsa' => $acct?->nsa,
            ];
        }

        if ($code->isExpired()) {
            if ($code->status === ProfileLinkCode::STATUS_PENDING) {
                $code->status = ProfileLinkCode::STATUS_EXPIRED;
                $code->save();
            }
            return ['status' => 'expired_token', 'code' => 400];
        }

        return ['status' => 'authorization_pending', 'code' => 428];
    }

    /**
     * Aprovação pelo user logado (web). Vincula o perfil ao user e cunha a conta Nintendo.
     *
     * @return array{ok:bool,error?:string,profile?:Profile}
     */
    public function approve(User $user, string $userCode): array
    {
        $normalized = ProfileLinkCode::normalizeUserCode($userCode);
        if ($normalized === null) {
            return ['ok' => false, 'error' => 'invalid_user_code'];
        }

        return DB::transaction(function () use ($user, $normalized) {
            $code = ProfileLinkCode::where('user_code', $normalized)
                ->lockForUpdate()->latest('id')->first();

            if (!$code) {
                return ['ok' => false, 'error' => 'code_not_found'];
            }
            if ($code->status === ProfileLinkCode::STATUS_APPROVED) {
                // idempotente: se foi este user quem aprovou, ok
                if ((int) $code->user_id === (int) $user->id) {
                    return ['ok' => true, 'profile' => $code->profile];
                }
                return ['ok' => false, 'error' => 'already_approved'];
            }
            if ($code->status !== ProfileLinkCode::STATUS_PENDING || $code->isExpired()) {
                return ['ok' => false, 'error' => 'expired_or_invalid'];
            }

            $profile = $code->profile;
            if (!$profile) {
                return ['ok' => false, 'error' => 'profile_missing'];
            }

            // Vincula o perfil ao user e cunha a conta Nintendo dedicada.
            $profile->user_id = $user->id;
            $profile->status = Profile::STATUS_LINKED;
            $profile->linked_at = now();
            $profile->save();

            $this->accounts->forProfile($profile->fresh());

            $code->status = ProfileLinkCode::STATUS_APPROVED;
            $code->user_id = $user->id;
            $code->approved_at = now();
            $code->save();

            if ($profile->device_id) {
                $this->touchConsoleLink($profile, $profile->device_id);
            }

            return ['ok' => true, 'profile' => $profile->fresh()];
        });
    }

    /** Nega um código pendente (ação do user no painel). */
    public function deny(string $userCode): bool
    {
        $normalized = ProfileLinkCode::normalizeUserCode($userCode);
        if ($normalized === null) {
            return false;
        }
        $code = ProfileLinkCode::where('user_code', $normalized)
            ->where('status', ProfileLinkCode::STATUS_PENDING)->latest('id')->first();
        if (!$code) {
            return false;
        }
        $code->status = ProfileLinkCode::STATUS_DENIED;
        $code->save();
        return true;
    }

    /** Registra/atualiza o vínculo perfil<->console no histórico e marca ativo. */
    private function touchConsoleLink(Profile $profile, string $deviceId): void
    {
        // demais consoles do perfil deixam de ser o ativo
        ConsoleProfileLink::where('profile_id', $profile->id)
            ->where('device_id', '!=', $deviceId)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        $link = ConsoleProfileLink::firstOrNew([
            'profile_id' => $profile->id,
            'device_id' => $deviceId,
        ]);
        if (!$link->exists) {
            $link->first_seen_at = now();
        }
        $link->is_active = true;
        $link->last_seen_at = now();
        $link->save();

        if ($profile->device_id !== $deviceId) {
            $profile->device_id = $deviceId;
            $profile->save();
        }
    }

    /** ABCD-EFGH sem caracteres confusos (mesmo alfabeto do DeviceCodeController). */
    private function makeUserCode(): string
    {
        $alphabet = str_split('ABCDEFGHJKLMNPQRSTUVWXYZ23456789');
        $pick = function (int $n) use ($alphabet) {
            $s = '';
            for ($i = 0; $i < $n; $i++) {
                $s .= $alphabet[random_int(0, count($alphabet) - 1)];
            }
            return $s;
        };
        // garante unicidade
        for ($i = 0; $i < 15; $i++) {
            $candidate = $pick(4) . '-' . $pick(4);
            if (!ProfileLinkCode::where('user_code', $candidate)->exists()) {
                return $candidate;
            }
        }
        return $pick(4) . '-' . $pick(4);
    }
}
