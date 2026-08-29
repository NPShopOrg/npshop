<?php

namespace App\Http\Controllers;

use App\Services\NintendoAccountService;
use Illuminate\Http\Request;

/**
 * Resolve a conta Nintendo NPShop de um device — chamado pelo online/auth.js (MITM na VPS)
 * pra AFIRMAR a conta emitida por nós em vez do hardcode/auto-learn.
 *
 *   GET /api/hb/nintendo-account?device_id=<did16>  (gate: X-NPS-Internal-Secret + localhost)
 *     -> { ok, naid, nsa, dev_account, user_id }  |  404 { ok:false }
 */
class HbNintendoAccountController extends Controller
{
    public function __construct(private NintendoAccountService $accounts)
    {
    }

    public function resolve(Request $req)
    {
        if (!$this->internalOk($req)) {
            return response()->json(['ok' => false, 'error' => 'forbidden'], 403);
        }

        $deviceId = (string) $req->query('device_id', $req->header('X-Device-ID', ''));
        $rec = $this->accounts->forDevice($deviceId);
        if (!$rec) {
            return response()->json(['ok' => false, 'error' => 'no_account_for_device'], 404);
        }

        // [NPShop] Apelido e friend code do usuário PAREADO (DeviceCode device->user). O console
        // mostrava "NPShop" fixo pra todo mundo; com isto ele mostra o nome de quem está logado.
        // Cosmético e seguro: não altera nenhum id, só o campo de texto que o perfil já tinha.
        // Sanitizado para o que o perfil de Conta Nintendo aceita (ASCII imprimível, 10 chars).
        $user = \App\Models\User::find($rec['user_id']);
        $nickname = trim(preg_replace('/[^\x20-\x7E]/', '', (string) ($user->name ?? '')));
        $nickname = $nickname !== '' ? mb_substr($nickname, 0, 10) : 'NPShop';

        return response()->json([
            'ok' => true,
            'naid' => $rec['naid'],
            'nsa' => $rec['nsa'],
            'dev_account' => $rec['dev_account'],
            'user_id' => $rec['user_id'],
            'nickname' => $nickname,
            'friend_code' => \App\Models\NintendoAccount::where('user_id', $rec['user_id'])
                ->whereNotNull('friend_code')->value('friend_code'),
        ]);
    }

    /**
     * Gerador de conta (bundle de injeção). O NRO chama com X-Device-ID; resolvemos o user
     * pareado (apelido) e fazemos PROXY pro gerador do online/auth.js (127.0.0.1:18080), que
     * emite o bundle pelas MESMAS primitivas dos endpoints (o injetado no save ≡ o servido).
     * mode=npshop-local => perfil NPShop-nativo SEPARADO do importado (por slot), p/ saves locais.
     *   POST /api/hb/account/provision  {mode?, slot?, nickname?}  (X-Device-ID)
     *     -> { ok, mode, naid, nsa, devacct, nickname, files{}, baas_record, register }
     */
    public function provision(Request $req)
    {
        $deviceId = $this->accounts->normalizeDeviceId(
            (string) ($req->header('X-Device-ID', '') ?: $req->input('device_id', ''))
        );
        if ($deviceId === null) {
            return response()->json(['ok' => false, 'error' => 'invalid_device_id'], 400);
        }

        $mode = $req->input('mode') === 'npshop-local' ? 'npshop-local' : 'device';
        $slot = (int) $req->input('slot', 0);

        // apelido: modo device = user pareado; modo local = escolhido (fallback user/NPShop)
        $userId = $this->accounts->resolveUserIdForGate($deviceId);
        $user = $userId ? \App\Models\User::find($userId) : null;
        if ($mode === 'device' && !$user) {
            return response()->json(['ok' => false, 'error' => 'device_not_paired'], 404);
        }
        $nickname = $mode === 'npshop-local'
            ? (string) ($req->input('nickname') ?: ($user->name ?? 'NPShop'))
            : (string) ($user->name ?? 'NPShop');
        $nickname = trim(preg_replace('/[^\x20-\x7E]/', '', $nickname));
        $nickname = $nickname !== '' ? mb_substr($nickname, 0, 10) : 'NPShop';

        // [NPShop 19/ago] SEM override de naid/nsa: o provision DEVE device-derivar (deriveDetHex16),
        // igual ao RESTO do auth.js (users/me, baas, register). O override forUser (conta random do DB)
        // causava split naid: injetava a84e71 mas o server servia dec6df7d -> NA<->NSA mismatch ->
        // "conta indisponível" ao entrar no MK8D. Cross-console (conta segue o user) fica p/ depois,
        // quando TODO o auth.js for account-based. Agora: inject == server (device-derived) + contents
        // exatos do endpoint (user.json seed/tokens/baas). $overrides vazio.
        $overrides = [];

        $secret = (string) config('homebrew.nps_internal_secret', '');
        try {
            $resp = \Illuminate\Support\Facades\Http::withHeaders([
                'X-NPS-Internal-Secret' => $secret,
                'Content-Type' => 'application/json',
            ])->timeout(8)->post(config('homebrew.online_auth_base').'/npshop/account/provision', array_merge([
                'device_id' => $deviceId,
                'mode' => $mode,
                'slot' => $slot,
                'nickname' => $nickname,
            ], $overrides));
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => 'generator_unreachable'], 502);
        }
        if (!$resp->ok()) {
            return response()->json(['ok' => false, 'error' => 'generator_error', 'status' => $resp->status()], 502);
        }

        return response()->json($resp->json());
    }

    /**
     * Prepara o vínculo de PERFIL p/ a importação nativa de conta. O NRO chama com X-Device-ID +
     * {account_uid, nickname} (o perfil ATIVO). Fazemos PROXY pro online/auth.js, que cria o
     * vínculo (/api/auth/profile/start) e stasha por device; o webview do applet exibe o QR/código.
     *   POST /api/hb/profile/link-prepare  {account_uid, nickname?}  (X-Device-ID)
     *     -> { ok, user_code, qr_url, already_linked }
     */
    public function linkPrepare(Request $req)
    {
        $deviceId = $this->accounts->normalizeDeviceId(
            (string) ($req->header('X-Device-ID', '') ?: $req->input('device_id', ''))
        );
        if ($deviceId === null) {
            return response()->json(['ok' => false, 'error' => 'invalid_device_id'], 400);
        }
        $accountUid = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string) $req->input('account_uid', '')));
        if (!preg_match('/^[0-9A-F]{16,32}$/', $accountUid)) {
            return response()->json(['ok' => false, 'error' => 'invalid_account_uid'], 400);
        }
        $nickname = trim(preg_replace('/[^\x20-\x7E]/', '', (string) $req->input('nickname', '')));
        $nickname = mb_substr($nickname, 0, 32);

        $secret = (string) config('homebrew.nps_internal_secret', '');
        try {
            $resp = \Illuminate\Support\Facades\Http::withHeaders([
                'X-NPS-Internal-Secret' => $secret,
                'Content-Type' => 'application/json',
            ])->timeout(8)->post(config('homebrew.online_auth_base').'/npshop/plink/prepare', [
                'device_id' => $deviceId,
                'account_uid' => $accountUid,
                'nickname' => $nickname,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => 'generator_unreachable'], 502);
        }

        return response()->json($resp->json(), $resp->ok() ? 200 : 502);
    }

    /**
     * INVENTÁRIO: o NRO reporta os perfis INJETADOS no console. Fonte de verdade = o que está
     * de fato no console. Faz upsert de Profile(device_id,account_uid) -> conta(naid,nsa) + device
     * link(devacct). Cross-console: se a conta (naid) já existe, o perfil vincula ao MESMO user
     * (mesmo user em outra console); senão cai no dono pareado do console.
     *   POST /api/hb/profile/injected  {profiles:[{account_uid,naid,nsa,devacct?,nickname?}]}  (X-Device-ID)
     *     -> { ok, count, profiles:[{account_uid,naid,user_id,profile_id}] }
     */
    public function reportInjected(Request $req)
    {
        $deviceId = $this->accounts->normalizeDeviceId(
            (string) ($req->header('X-Device-ID', '') ?: $req->input('device_id', ''))
        );
        if ($deviceId === null) {
            return response()->json(['ok' => false, 'error' => 'invalid_device_id'], 400);
        }
        $profiles = $req->input('profiles', []);
        if (!is_array($profiles)) {
            return response()->json(['ok' => false, 'error' => 'invalid_profiles'], 422);
        }

        $ownerUserId = $this->accounts->resolveUserIdForGate($deviceId); // dono do console (fallback)
        $hex16 = fn ($x) => strtolower(preg_replace('/[^0-9A-Fa-f]/', '', (string) $x));
        $out = [];

        foreach (array_slice($profiles, 0, 16) as $p) {
            if (!is_array($p)) {
                continue;
            }
            $accountUid = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string) ($p['account_uid'] ?? '')));
            $naid = $hex16($p['naid'] ?? '');
            $nsa = $hex16($p['nsa'] ?? '');
            $devacct = $hex16($p['devacct'] ?? '');
            $nickname = trim(preg_replace('/[^\x20-\x7E]/', '', (string) ($p['nickname'] ?? '')));
            if (!preg_match('/^[0-9A-F]{16,32}$/', $accountUid) || !preg_match('/^[0-9a-f]{16}$/', $naid)) {
                continue;
            }

            // dono da conta: se a conta (naid) já existe, mantém o user dela (cross-console); senão o dono do console.
            $existing = \App\Models\NintendoAccount::where('naid', $naid)->first();
            $userId = $existing->user_id ?? $ownerUserId;
            if (!$userId) {
                continue; // sem dono resolvível -> ignora este perfil
            }

            $rec = \Illuminate\Support\Facades\DB::transaction(function () use ($userId, $naid, $nsa, $devacct, $deviceId, $accountUid, $nickname) {
                $acct = \App\Models\NintendoAccount::firstOrNew(['user_id' => $userId, 'naid' => $naid]);
                if ($nsa !== '') {
                    $acct->nsa = $nsa;
                }
                if (!$acct->exists) {
                    $acct->is_primary = !\App\Models\NintendoAccount::where('user_id', $userId)
                        ->where('is_primary', true)->exists();
                }
                $acct->save();

                if ($devacct !== '') {
                    $link = \App\Models\NintendoDeviceLink::firstOrNew([
                        'device_id' => $deviceId, 'nintendo_account_id' => $acct->id,
                    ]);
                    $link->dev_account = $devacct;
                    $link->save();
                }

                $profile = \App\Models\Profile::firstOrNew(['device_id' => $deviceId, 'account_uid' => $accountUid]);
                $profile->user_id = $userId;
                $profile->nintendo_account_id = $acct->id;
                if ($nickname !== '') {
                    $profile->nickname = mb_substr($nickname, 0, 32);
                }
                $profile->status = \App\Models\Profile::STATUS_LINKED;
                $profile->nsa_registered_at = now();
                $profile->last_seen_at = now();
                $profile->save();

                return ['account_id' => $acct->id, 'profile_id' => $profile->id, 'user_id' => (int) $userId];
            });

            $out[] = [
                'account_uid' => $accountUid,
                'naid' => $naid,
                'user_id' => $rec['user_id'],
                'profile_id' => $rec['profile_id'],
            ];
        }

        return response()->json(['ok' => true, 'count' => count($out), 'profiles' => $out]);
    }

    /**
     * Gate de ACESSO ONLINE por device (soft-launch): allowed = premium OU beta-tester.
     *   GET /api/hb/online-access?device_id=<did16>  (gate: X-NPS-Internal-Secret + localhost)
     *     -> { ok:true, allowed, is_premium, is_beta, user_id }
     * O online/auth.js chama isto pelo DID e libera o NSO membership só se allowed=true.
     */
    public function onlineAccess(Request $req)
    {
        if (!$this->internalOk($req)) {
            return response()->json(['ok' => false, 'error' => 'forbidden'], 403);
        }

        $deviceId = (string) $req->query('device_id', $req->header('X-Device-ID', ''));
        $userId = $this->accounts->resolveUserIdForGate($deviceId);
        $user = $userId ? \App\Models\User::find($userId) : null;

        $isPremium = $user ? (bool) ($user->premiumAccessSnapshot()['is_premium'] ?? false) : false;
        $isBeta = app(\App\Services\HbAppUpdateService::class)->isBetaEligible($user, $deviceId);

        return response()->json([
            'ok' => true,
            'allowed' => ($isPremium || $isBeta),
            'is_premium' => $isPremium,
            'is_beta' => $isBeta,
            'user_id' => $userId,
        ]);
    }

    /**
     * Interface legada de resolucao de identidade para integracoes self-hosted.
     * Mapeia o NSA/baasUserID do console para um PID estavel em faixa segura.
     *   GET /api/nsa?id=<nsa>  ->  { "pid": <pid-estavel> }
     */
    public function nsaResolve(Request $req)
    {
        $id = (string) $req->query('id', '');
        if ($id === '' || !ctype_digit($id) || $id === '0') {
            return response()->json(['error' => 'bad id'], 404);
        }
        // Nao devolvemos o NSA cru: valores reais podem estourar int64 e quebrar clientes que
        // esperam um PID em faixa limitada. O PID emitido abaixo e deterministico por console.
        $pid = 1800000000 + (((int) sprintf('%u', crc32($id))) % 100000000);
        return response()->json(['pid' => $pid]);
    }

    /**
     * Gate interno opcional para integrações comunitárias self-hosted.
     */
    public function onlineCheck(Request $req)
    {
        $key = (string) config('homebrew.internal_online_key', '');
        if ($key !== '' && !hash_equals($key, (string) $req->header('X-Internal-Key', ''))) {
            return response()->json(['allow' => false, 'reason' => 'bad-key'], 403);
        }
        return response()->json(['allow' => true, 'reason' => '']);
    }

    /** Passa uma string JSON já montada (pra emitir uint64 sem estourar o int do PHP). */
    private function rawJson(string $json): string
    {
        return $json;
    }

    /** Gate interno: segredo compartilhado + origem localhost (o online server fala em nome do console). */
    private function internalOk(Request $req): bool
    {
        $secret = (string) config('homebrew.nps_internal_secret', '');
        return $secret !== ''
            && hash_equals($secret, (string) $req->header('X-NPS-Internal-Secret', ''))
            && in_array($req->ip(), ['127.0.0.1', '::1'], true);
    }
}
