<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Wishlist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WishlistController extends Controller
{
    /** Página /lista-de-desejos: capas dos jogos desejados (que ainda têm share ativo). */
    public function index()
    {
        $user = Auth::user();
        $titleIds = $user->wishlistedTitleIds();

        $games = collect();
        if ($titleIds !== []) {
            $games = $this->catalogBase()
                ->whereIn(DB::raw('UPPER(TRIM(games.titleid))'), $titleIds)
                ->select('games.*')
                ->orderByDesc('games.id')
                ->get()
                ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))
                ->values();
        }

        // Mantém a ordem da wishlist (mais recente primeiro) e marca os que sumiram do catálogo.
        $order = array_flip($titleIds);
        $games = $games->sortBy(fn ($g) => $order[strtoupper(trim((string) $g->titleid))] ?? PHP_INT_MAX)->values();

        $availableCount = $games->count();
        $missingCount = count($titleIds) - $availableCount;

        return view('wishlist.index', compact('games', 'availableCount', 'missingCount'));
    }

    /** Toggle (AJAX): adiciona/remove um titleid da wishlist. */
    public function toggle(Request $request)
    {
        $data = $request->validate([
            'titleid' => ['required', 'string', 'max:32'],
        ]);

        $user = Auth::user();
        $titleId = strtoupper(trim($data['titleid']));

        $existing = Wishlist::where('user_id', $user->id)
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->first();

        if ($existing) {
            $existing->delete();
            $wishlisted = false;
        } else {
            Wishlist::create(['user_id' => $user->id, 'titleid' => $titleId]);
            $wishlisted = true;
        }

        return response()->json([
            'ok' => true,
            'wishlisted' => $wishlisted,
            'count' => $user->wishlists()->count(),
        ]);
    }

    /** Mesma base do DiscoverController: catálogo b2 ativo com share ativo. */
    private function catalogBase()
    {
        // game_shares deixou de ser requisito de visibilidade — gate único
        // = Game::scopeVisible (status=active + is_active). Sem isso, um título
        // com titleid na wishlist mas sem share não era encontrado no catálogo.
        return Game::query()
            ->visible()
            ->where('games.storage_provider', 'b2');
    }
}
