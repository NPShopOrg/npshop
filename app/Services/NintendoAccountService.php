<?php

namespace App\Services;

use App\Models\ConsoleState;
use App\Models\DeviceCode;
use App\Models\NintendoAccount;
use App\Models\NintendoDeviceLink;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * NPShop como AUTORIDADE de conta Nintendo.
 *
 * Modelo 1:N — um user NPShop pode ter VÁRIAS contas Nintendo (naid/nsa), uma por perfil.
 * A conta is_primary é a "canônica" do user (contrato legado /api/hb/nintendo-account,
 * consumido pelo online/auth.js — NÃO alterado nesta fase).
 *
 *   forUser()    -> conta primária do user (cria se não existir).
 *   forProfile() -> conta DEDICADA de um perfil (1 perfil = 1 conta Nintendo).
 *   forDevice()  -> device -> user -> conta primária (compat com o MITM atual).
 */
class NintendoAccountService
{
    /** Conta PRIMÁRIA do user (cria se não existir). */
    public function forUser(User $user): NintendoAccount
    {
        $acct = NintendoAccount::where('user_id', $user->id)->where('is_primary', true)->first()
            ?? NintendoAccount::where('user_id', $user->id)->orderBy('id')->first();

        if ($acct) {
            if (!$acct->is_primary) {
                $acct->is_primary = true;
                $acct->save();
            }
            return $acct;
        }

        return NintendoAccount::create([
            'user_id' => $user->id,
            'is_primary' => true,
            'naid' => $this->uniqueHex16('naid'),
            'nsa' => $this->uniqueHex16('nsa'),
        ]);
    }

    /**
     * Conta Nintendo DEDICADA de um perfil (1 perfil = 1 conta, cunhada aqui). A primeira
     * conta de um user vira is_primary. Idempotente: se o perfil já tem conta, retorna-a.
     */
    public function forProfile(Profile $profile): NintendoAccount
    {
        if ($profile->nintendo_account_id) {
            $existing = NintendoAccount::find($profile->nintendo_account_id);
            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($profile) {
            $hasPrimary = NintendoAccount::where('user_id', $profile->user_id)
                ->where('is_primary', true)->exists();

            $acct = NintendoAccount::create([
                'user_id' => $profile->user_id,
                'is_primary' => !$hasPrimary,
                'label' => $profile->nickname,
                'naid' => $this->uniqueHex16('naid'),
                'nsa' => $this->uniqueHex16('nsa'),
            ]);

            $profile->nintendo_account_id = $acct->id;
            $profile->nsa_registered_at = now();
            $profile->save();

            return $acct;
        });
    }

    /**
     * Resolve um device_id -> user -> conta PRIMÁRIA, criando o vínculo do device
     * (dev_account) se novo. Contrato inalterado (MITM atual espera 1 conta por device).
     *
     * @return array{naid:string,nsa:string,dev_account:string,user_id:int}|null
     */
    public function forDevice(string $deviceId): ?array
    {
        $deviceId = $this->normalizeDeviceId($deviceId);
        if ($deviceId === null) {
            return null;
        }

        // [NPShop] match FUZZY (14 hex baixos), IGUAL ao gate de online: o DID da Nintendo (60..)
        // difere do id NPShop (00..) só no byte alto, então o exato falhava e forDevice devolvia
        // NULL -> o caminho autoritativo (NPS_ISSUED_ACCT) nunca ativava. Fuzzy resolve o console.
        $userId = $this->resolveUserIdForGate($deviceId);
        if (!$userId) {
            return null;
        }
        $user = User::find($userId);
        if (!$user) {
            return null;
        }

        // [NPShop] Identidade DETERMINÍSTICA por-device (não random): mesmo console -> mesmo
        // naid/nsa/dev_account SEMPRE. Estável a re-injeções de conta (o uniqueHex16 random mudava
        // a cada regeneração -> PID=crc32(nsa) mudava -> quebrava MK8D/2618-0201 + S2/2122-2403) e
        // ÚNICA por console (evita colisão de PID quando 2 consoles caem no mesmo user NPShop).
        $naid = $this->deriveHex16($deviceId, 'naid');
        $nsa = $this->deriveHex16($deviceId, 'nsa');
        $devAcct = $this->deriveHex16($deviceId, 'devacct');

        return DB::transaction(function () use ($user, $deviceId, $naid, $nsa, $devAcct) {
            // conta DEDICADA por device (chaveada pelo naid determinístico), não a primária
            // compartilhada do user -> cada console tem identidade própria e estável. firstOrNew
            // pelo naid determinístico = idempotente (mesmo device -> mesma linha sempre).
            $acct = NintendoAccount::firstOrNew(['user_id' => $user->id, 'naid' => $naid]);
            $acct->nsa = $nsa;
            if (!$acct->exists) {
                $acct->is_primary = !NintendoAccount::where('user_id', $user->id)
                    ->where('is_primary', true)->exists();
            }
            $acct->save();

            $link = NintendoDeviceLink::firstOrNew(['device_id' => $deviceId]);
            $link->dev_account = $devAcct;
            $link->nintendo_account_id = $acct->id;
            $link->save();

            return [
                'naid' => $acct->naid,
                'nsa' => $acct->nsa,
                'dev_account' => $link->dev_account,
                'user_id' => (int) $user->id,
            ];
        });
    }

    /**
     * Deriva um id de 16 hex DETERMINÍSTICO e estável para um device. Seed = 14 hex BAIXOS do
     * device_id (idênticos entre o DID da Nintendo 60.. e o id NPShop 00.. — só o byte alto muda)
     * + user_id (o "detalhe de perfil") + APP_KEY (segredo). Mesmo (device,user) -> mesmo id sempre;
     * kinds diferentes (naid/nsa/devacct) -> ids diferentes. SEM random -> imune a re-injeção.
     */
    private function deriveHex16(string $deviceId, string $kind): string
    {
        // ⚠️ MESMA fórmula do NRO (SaveManager::injectVgcNasRecord) pra o on-disk injetado BATER
        // com o que o auth.js serve (NPS_ISSUED_ACCT). Seed = 14 hex BAIXOS (idênticos entre o DID
        // da Nintendo 60.. e o id NPShop 00.. — só o byte alto muda), minúsculo. SEM segredo: o NRO
        // não tem a app.key, e estabilidade não exige segredo (acesso é gateado à parte).
        $seed = strtolower(substr($deviceId, -14));
        return substr(hash('sha256', 'npshop-nintendo-id-v1|' . $kind . '|' . $seed), 0, 16);
    }

    /** device_id -> user_id via DeviceCode aprovado, fallback ConsoleState (igual DeviceAuth/VGC). */
    private function resolveUserId(string $deviceId): ?int
    {
        $uid = (int) (DeviceCode::where('device_id', $deviceId)
            ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
            ->orderByDesc('id')->value('user_id') ?? 0);
        if ($uid <= 0) {
            $uid = (int) (ConsoleState::where('device_id', $deviceId)
                ->orderByDesc('updated_at')->value('user_id') ?? 0);
        }
        return $uid > 0 ? $uid : null;
    }

    /**
     * Como resolveUserId, mas com fallback FUZZY pelos 7 bytes baixos (14 hex finais): o DID da
     * Nintendo (ex.: 60660916292FF00F) e o id NPShop (ex.: 00660916292FF00F) diferem SÓ no byte
     * alto — os 14 hex finais são idênticos. Usado SÓ pelo gate de acesso online (NÃO altera o
     * resolveUserId do fluxo de conta, pra não mudar o comportamento existente do resolve).
     */
    public function resolveUserIdForGate(string $deviceId): ?int
    {
        $norm = $this->normalizeDeviceId($deviceId);
        if ($norm === null) {
            return null;
        }
        // 1) exato (fluxo normal)
        $uid = $this->resolveUserId($norm);
        if ($uid) {
            return $uid;
        }
        // 2) fallback por 14 hex finais (só p/ ids de 16 hex = DID/id de console)
        if (strlen($norm) === 16) {
            $low14 = substr($norm, -14);
            $uid = (int) (DeviceCode::whereRaw('UPPER(device_id) LIKE ?', ['%'.$low14])
                ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
                ->orderByDesc('id')->value('user_id') ?? 0);
            if ($uid <= 0) {
                $uid = (int) (ConsoleState::whereRaw('UPPER(device_id) LIKE ?', ['%'.$low14])
                    ->orderByDesc('updated_at')->value('user_id') ?? 0);
            }
            return $uid > 0 ? $uid : null;
        }
        return null;
    }

    /** Normaliza device_id: hex maiúsculo (16/32/40). Retorna null se inválido. */
    public function normalizeDeviceId(string $deviceId): ?string
    {
        $deviceId = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $deviceId));
        return preg_match('/^[0-9A-F]{16,64}$/', $deviceId) ? $deviceId : null;
    }

    /** 16-hex (8 bytes) único na coluna. */
    private function uniqueHex16(string $column, string $table = 'nintendo_accounts'): string
    {
        for ($i = 0; $i < 12; $i++) {
            $hex = bin2hex(random_bytes(8)); // 16-hex lowercase
            $exists = DB::table($table)->where($column, $hex)->exists();
            if (!$exists) {
                return $hex;
            }
        }
        // colisão improvável 12x; usa timestamp-derivado como último recurso
        return substr(bin2hex(random_bytes(8)), 0, 16);
    }
}
