<?php

namespace App\Http\Controllers;

use App\Models\User;

class UserSummaryController extends Controller
{
    public function index()
    {
        $me = \Auth::user();
        abort_unless($me && ($me->type ?? null) === 'super admin', 403);

        // Ajuste os relacionamentos/contagens conforme seus models
        $users = User::query()
            ->withCount([
                'games as counts_games',
                'consoles as counts_consoles',
                'saves as counts_saves',
            ])
            ->get(['id','name','email','google_token']);

        return $users->map(fn($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'google_token' => $u->google_token, // null/'' => checkbox desmarcado
            'counts' => [
                'games'    => (int)($u->counts_games ?? 0),
                'consoles' => (int)($u->counts_consoles ?? 0),
                'saves'    => (int)($u->counts_saves ?? 0),
            ],
        ]);
    }
}
