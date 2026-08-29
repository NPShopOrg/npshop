<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use App\Models\User;

class CompanionAuthController extends Controller
{
    /**
     * Exibe a tela de confirmação no navegador (ou já aprova direto se preferir UX fluida).
     */
    public function promptLogin(Request $request)
    {
        $token = $request->query('token');

        if (!$token || strlen($token) < 32) {
            return response("Token de autenticação inválido ou ausente.", 400);
        }

        // Você pode retornar uma view bonita pedindo para o usuário clicar em "Autorizar Aplicativo"
        // Ou, para máxima conveniência, aprovar automaticamente já que o middleware 'auth' garantiu o login
        return view('auth.companion-prompt', ['token' => $token]);
    }

    /**
     * O usuário clica no botão "Autorizar" no navegador.
     */
    public function approveLogin(Request $request)
    {
        $token = $request->input('token');
        $user = $request->user();

        if (!$token) {
            return redirect()->back()->with('error', 'Token ausente.');
        }

        // Salva no Cache que este token foi aprovado por este usuário
        Log::info("Companion Auth Approved: Token {$token} for User {$user->id}");
        Cache::put("companion_auth_{$token}", $user->id, 300); // Expira em 5 minutos

        return view('auth.companion-success');
    }

    /**
     * Endpoint API (consumido pelo aplicativo Python/Qt).
     * O app faz polling a cada 2 segundos esperando o status mudar para 'approved'.
     */
    public function checkStatus(Request $request)
    {
        $token = $request->input('token');

        if (!$token) {
            return response()->json(['status' => 'pending'], 400);
        }

        $userId = Cache::get("companion_auth_{$token}");
        Log::info("Companion Auth Poll: Token {$token}, Result: " . ($userId ?? 'pending'));

        if (!$userId) {
            return response()->json(['status' => 'pending']);
        }

        $user = User::find($userId);

        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Usuário inválido.'], 400);
        }

        // Se usar Laravel Sanctum para tokens de API:
        $apiToken = $user->createToken('NPShop_Companion_App')->plainTextToken;

        // Limpa o Cache para que o token não seja reutilizado
        Cache::forget("companion_auth_{$token}");

        return response()->json([
            'status' => 'approved',
            'api_token' => $apiToken,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ]
        ]);
    }
}
