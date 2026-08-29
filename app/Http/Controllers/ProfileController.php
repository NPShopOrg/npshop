<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Services\ProfileLinkService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Painel de perfis do user. Oferece as DUAS travessias:
 *   - conta -> console -> perfil (agrupado por console)
 *   - conta -> perfil -> console (lista de perfis + console atual)
 */
class ProfileController extends Controller
{
    public function __construct(private readonly ProfileLinkService $links)
    {
    }

    public function index(Request $r)
    {
        $user = Auth::user();

        $profiles = $user->profiles()
            ->with(['nintendoAccount', 'console', 'consoleState', 'consoleLinks'])
            ->orderByDesc('linked_at')
            ->get();

        // conta -> console -> perfil : agrupa perfis por device_id (console)
        $byConsole = $profiles->groupBy('device_id')->map(function ($group, $deviceId) {
            $console = $group->first()->console ?? $group->first()->consoleState;
            return [
                'device_id' => $deviceId,
                'console_name' => $console->console_name ?? $console->alias ?? null,
                'profiles' => $group,
            ];
        })->values();

        return view('profiles.index', [
            'profiles' => $profiles,          // conta -> perfil -> console
            'byConsole' => $byConsole,        // conta -> console -> perfil
            'nintendoAccounts' => $user->nintendoAccounts()->orderByDesc('is_primary')->get(),
        ]);
    }

    /** Desvincula um perfil da conta NPShop (não apaga a identidade Nintendo cunhada). */
    public function unlink(Request $r, Profile $profile)
    {
        abort_unless((int) $profile->user_id === (int) Auth::id(), 403);

        $profile->status = Profile::STATUS_REVOKED;
        $profile->device_id = null;
        $profile->save();
        $profile->consoleLinks()->update(['is_active' => false]);

        return back()->with('status', 'Perfil desvinculado.');
    }

    /** Renomeia o apelido de um perfil (label da conta Nintendo acompanha). */
    public function rename(Request $r, Profile $profile)
    {
        abort_unless((int) $profile->user_id === (int) Auth::id(), 403);

        $data = $r->validate(['nickname' => 'required|string|max:64']);
        $profile->nickname = $data['nickname'];
        $profile->save();

        if ($profile->nintendoAccount) {
            $profile->nintendoAccount->update(['label' => $data['nickname']]);
        }

        return back()->with('status', 'Apelido atualizado.');
    }
}
