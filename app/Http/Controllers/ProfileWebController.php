<?php

namespace App\Http\Controllers;

use App\Models\ProfileLinkCode;
use App\Services\ProfileLinkService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lado NAVEGADOR do vínculo de perfil. Espelho de DeviceWebController, mas liga
 * perfil -> conta NPShop e cunha a conta Nintendo na aprovação.
 */
class ProfileWebController extends Controller
{
    public function __construct(private readonly ProfileLinkService $links)
    {
    }

    /** GET /perfil/vincular — tela de digitar/confirmar o código do perfil. */
    public function form(Request $r)
    {
        $user = Auth::user();

        // Voltou do login com um code pendente na sessão -> aprova aqui.
        if ($user && $r->session()->has('pending_profile_user_code')) {
            $code = (string) $r->session()->pull('pending_profile_user_code');
            $res = $this->links->approve($user, $code);
            if ($res['ok']) {
                return redirect()->route('profiles.index')
                    ->with('status', 'Perfil vinculado com sucesso!');
            }
        }

        return view('auth.profile-link', [
            'q' => (string) $r->query('code', ''),
        ]);
    }

    /** POST /perfil/vincular — usuário confirma o código exibido no console. */
    public function approve(Request $r)
    {
        $r->validate(
            ['user_code' => ['required', 'string', 'regex:/^[A-Za-z0-9]{4}-?[A-Za-z0-9]{4}$/']],
            [
                'user_code.required' => 'Informe o código exibido no console.',
                'user_code.regex' => 'Código inválido. Use o formato ABCD-EFGH.',
            ]
        );

        $user = Auth::user();
        if (!$user) {
            return back()->with('error', 'Faça login para vincular o perfil.');
        }

        $res = $this->links->approve($user, $r->input('user_code'));
        if (!$res['ok']) {
            return back()->with('error', $this->errorMessage($res['error'] ?? 'unknown'));
        }

        return redirect()->route('profiles.index')
            ->with('status', 'Perfil vinculado com sucesso.');
    }

    /** GET /perfil/vincular/qr — chega via QR (?code=). Se deslogado, guarda e manda logar. */
    public function qrAuto(Request $r)
    {
        $code = ProfileLinkCode::normalizeUserCode((string) $r->query('code', ''));
        if ($code === null) {
            return redirect()->route('profiles.link.form')
                ->withErrors(['user_code' => 'Código ausente ou inválido']);
        }

        $user = Auth::user();
        if (!$user) {
            $r->session()->put('pending_profile_user_code', $code);
            return redirect()->route('login')
                ->with('info', 'Faça login para vincular o perfil.');
        }

        $res = $this->links->approve($user, $code);
        if (!$res['ok']) {
            return redirect()->route('profiles.link.form')
                ->withErrors(['user_code' => $this->errorMessage($res['error'] ?? 'unknown')]);
        }

        return redirect()->route('profiles.index')
            ->with('status', 'Perfil vinculado com sucesso!');
    }

    /** GET /perfil/vincular/status — polling JSON (opcional para a tela). */
    public function status(Request $r)
    {
        $code = ProfileLinkCode::normalizeUserCode((string) $r->query('code', ''));
        if ($code === null) {
            return response()->json(['ok' => false, 'error' => 'missing_code'], 400);
        }

        $rec = ProfileLinkCode::where('user_code', $code)->latest('id')->first();
        if (!$rec) {
            return response()->json(['ok' => true, 'status' => 'unknown', 'approved' => false]);
        }

        $user = Auth::user();
        $sameUser = $user && ((int) $rec->user_id === (int) $user->id);

        return response()->json([
            'ok' => true,
            'status' => $rec->status,
            'approved' => $rec->status === ProfileLinkCode::STATUS_APPROVED && $sameUser,
        ])->header('Cache-Control', 'no-store');
    }

    private function errorMessage(string $error): string
    {
        return match ($error) {
            'invalid_user_code' => 'Código inválido. Use o formato ABCD-EFGH.',
            'code_not_found' => 'Código não encontrado ou expirado.',
            'expired_or_invalid' => 'Código expirado. Gere um novo no console.',
            'already_approved' => 'Este código já foi usado por outra conta.',
            'profile_missing' => 'Perfil não encontrado. Tente novamente no console.',
            default => 'Não foi possível vincular o perfil. Tente novamente.',
        };
    }
}
