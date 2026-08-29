<?php

namespace App\Http\Controllers;

use App\Models\TitledbEntry;
use Illuminate\Support\Facades\DB;

class UpcomingController extends Controller
{
    /**
     * "Em breve" — próximos lançamentos para Nintendo Switch.
     *
     * Fonte: titledb_entries (chaveado por titleid, mesma chave da wishlist).
     * Mostramos títulos-base (titleid terminando em "000") com data de lançamento
     * futura que AINDA não estão na nossa biblioteca. Como a wishlist é por titleid,
     * o usuário pode acompanhar um lançamento antes de existir uma Game row — e o
     * comando wishlist:notify-available o avisa quando o jogo entra na biblioteca.
     */
    public function index()
    {
        $today = now()->toDateString();

        $entries = TitledbEntry::query()
            ->select(['titleid', 'title', 'icon_url', 'banner_url', 'release_date', 'developer', 'publisher'])
            // release_date no formato ISO YYYY-MM-DD e no futuro
            ->whereRaw("release_date REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'")
            ->where('release_date', '>', $today)
            ->whereNotNull('title')
            ->where('title', '!=', '')
            // apenas títulos-base (não updates/DLC) para uma lista limpa de "lançamentos"
            ->whereRaw('LOWER(titleid) LIKE ?', ['%000'])
            // exclui o que já está visível na nossa biblioteca
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('games')
                    ->whereColumn(DB::raw('LOWER(games.titleid)'), DB::raw('LOWER(titledb_entries.titleid)'))
                    ->where('games.status', 'active')
                    ->where('games.is_active', 1)
                    ->whereNull('games.deleted_at');
            })
            ->orderBy('release_date', 'asc')
            ->orderBy('title', 'asc')
            ->paginate(60)
            ->withQueryString();

        return view('upcoming.index', compact('entries'));
    }
}
