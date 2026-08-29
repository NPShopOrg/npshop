<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ponte social pro NEX server (Go). O grafo de amigos REUSA user_follows
 * (mútuo-aprovado = amigo) e o mapeamento NEX<->user é nintendo_accounts (nsa<->user_id).
 *
 * O Go manda/recebe o `nsa` em HEX (16) — não o PID decimal — pra evitar o footgun de
 * uint64 no PHP; o Go faz nsa<->pid via %016x / ParseUint(16). Tudo internal-secret gated.
 *
 * Rotas (api.php, grupo interno):
 *   GET  /api/hb/nex/friend-nsas?nsa=<16hex>     -> {nsa, friend_nsas:[...]}   (keystone)
 *   POST /api/hb/nex/presence  {nsa, online, ...} -> upsert user_presence
 *   GET  /api/hb/nex/presence?nsa=<16hex>          -> presença dos amigos
 */
class HbNexSocialController extends Controller
{
    private function assertInternal(Request $req): void
    {
        $secret = (string) config('homebrew.nps_internal_secret', '');
        if ($secret === '' || !hash_equals($secret, (string) $req->header('X-NPS-Internal-Secret', ''))) {
            abort(403, 'internal only');
        }
    }

    /** nsa (16hex) -> user_id via nintendo_accounts. 0 se não vinculado. */
    private function userIdForNsa(string $nsa): ?int
    {
        $nsa = strtolower(trim($nsa));
        if (!preg_match('/^[0-9a-f]{16}$/', $nsa)) {
            return null;
        }
        $uid = DB::table('nintendo_accounts')->whereRaw('LOWER(nsa) = ?', [$nsa])->value('user_id');
        return $uid ? (int) $uid : null;
    }

    /**
     * VERIFICAÇÃO DE CONTA NATIVA: o NEX (enforce) confirma aqui que o NSA do subject do JWT
     * é uma conta EMITIDA por nós (linha em nintendo_accounts). Aceita nsa (16hex) e, como
     * fallback, naid. Internal-secret gated. Resposta: {nsa, valid, user_id}.
     */
    public function accountExists(Request $req): JsonResponse
    {
        $this->assertInternal($req);
        $sub = strtolower(trim((string) $req->query('nsa', '')));
        $uid = $this->userIdForNsa($sub);
        if ($uid === null && preg_match('/^[0-9a-f]{16}$/', $sub)) {
            // fallback: alguns tokens trazem o naid no subject
            $uid = DB::table('nintendo_accounts')->whereRaw('LOWER(naid) = ?', [$sub])->value('user_id');
            $uid = $uid ? (int) $uid : null;
        }

        return response()->json([
            'nsa'     => $sub,
            'valid'   => $uid !== null,
            'user_id' => $uid,
        ]);
    }

    /**
     * KEYSTONE: os nsas dos amigos (follow aprovado MÚTUO) de quem tem esse nsa.
     * user_follows(user_id=Y, follower_id=X) = "X segue Y". Amigo = os dois sentidos aprovados.
     */
    public function friendNsas(Request $req): JsonResponse
    {
        $this->assertInternal($req);
        $nsa = (string) $req->query('nsa', '');
        $me = $this->userIdForNsa($nsa);
        if ($me === null) {
            return response()->json(['nsa' => $nsa, 'friend_nsas' => [], 'reason' => 'unlinked']);
        }

        // amigos = follower_id f tal que (f segue me aprovado) E (me segue f aprovado)
        $friendUserIds = DB::table('user_follows as a')
            ->join('user_follows as b', function ($j) {
                $j->on('b.user_id', '=', 'a.follower_id')->on('b.follower_id', '=', 'a.user_id');
            })
            ->where('a.user_id', $me)
            ->where('a.status', 'approved')
            ->where('b.status', 'approved')
            ->pluck('a.follower_id')
            ->all();

        if ($friendUserIds === []) {
            return response()->json(['nsa' => strtolower($nsa), 'friend_nsas' => []]);
        }

        // mapeia user_ids -> nsas (um user pode ter N contas Nintendo agora; devolve todas)
        $friendNsas = DB::table('nintendo_accounts')
            ->whereIn('user_id', $friendUserIds)
            ->whereNotNull('nsa')
            ->pluck('nsa')
            ->map(fn ($n) => strtolower((string) $n))
            ->unique()
            ->values()
            ->all();

        return response()->json(['nsa' => strtolower($nsa), 'friend_nsas' => $friendNsas]);
    }

    /** Upsert de presença. Chamado pelo nex-server (in-game) ou pelo app (online genérico). */
    public function setPresence(Request $req): JsonResponse
    {
        $this->assertInternal($req);
        $data = $req->validate([
            'nsa' => ['required', 'string', 'regex:/^[0-9a-fA-F]{16}$/'],
            'online' => ['nullable', 'boolean'],
            'presence_status' => ['nullable', 'integer', 'min:0', 'max:255'],
            'title_id' => ['nullable', 'string', 'max:16'],
            'game_key' => ['nullable', 'string', 'max:32'],
            'gathering_id' => ['nullable', 'integer'],
            'message' => ['nullable', 'string', 'max:120'],
            'ttl' => ['nullable', 'integer', 'min:1', 'max:86400'],
        ]);
        $uid = $this->userIdForNsa($data['nsa']);
        if ($uid === null) {
            return response()->json(['ok' => false, 'reason' => 'unlinked'], 200);
        }
        $ttl = (int) ($data['ttl'] ?? 120);
        DB::table('user_presence')->updateOrInsert(
            ['user_id' => $uid],
            [
                'online' => (bool) ($data['online'] ?? true),
                'presence_status' => (int) ($data['presence_status'] ?? 1),
                'title_id' => $data['title_id'] ?? null,
                'game_key' => $data['game_key'] ?? null,
                'gathering_id' => $data['gathering_id'] ?? null,
                'message' => $data['message'] ?? null,
                'updated_at' => now(),
                'expires_at' => now()->addSeconds($ttl),
            ]
        );
        return response()->json(['ok' => true]);
    }

    /** Presença dos amigos (online + o-que-jogam), pra superfície do site/app. */
    public function getPresence(Request $req): JsonResponse
    {
        $this->assertInternal($req);
        $me = $this->userIdForNsa((string) $req->query('nsa', ''));
        if ($me === null) {
            return response()->json(['friends' => []]);
        }
        $friendUserIds = DB::table('user_follows as a')
            ->join('user_follows as b', function ($j) {
                $j->on('b.user_id', '=', 'a.follower_id')->on('b.follower_id', '=', 'a.user_id');
            })
            ->where('a.user_id', $me)->where('a.status', 'approved')->where('b.status', 'approved')
            ->pluck('a.follower_id')->all();

        $friends = DB::table('user_presence')
            ->whereIn('user_id', $friendUserIds)
            ->where('online', true)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->get(['user_id', 'presence_status', 'title_id', 'game_key', 'gathering_id', 'message', 'updated_at']);

        return response()->json(['friends' => $friends]);
    }
}
