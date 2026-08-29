<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthApiController extends Controller
{
    public function loginEmailPassword(Request $r)
    {
        $data = $r->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        /** @var User|null $user */
        $user = User::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['ok'=>false,'error'=>'invalid_credentials'], 401);
        }

        // Bloqueado / deletado?
        if ((int)$user->delete_status === 1) {
            return response()->json(['ok'=>false,'error'=>'user_disabled'], 403);
        }

        // Mesmo check do seu controller: plano expirado (Owner)
        if (strcasecmp($user->type, 'Owner') === 0) {
            $plan = $user->plan ? Plan::find($user->plan) : null;
            if ($plan && $plan->duration !== 'lifetime') {
                $d1 = new \DateTime($user->plan_expire_date);
                $d2 = new \DateTime(date('Y-m-d'));
                $days = (int)$d2->diff($d1)->format('%r%a');
                if ($days <= 0) {
                    // rebaixa plano
                    $user->assignPlan(1);
                    return response()->json(['ok'=>false,'error'=>'plan_expired'], 402);
                }
            }
        }

        // Gera token Sanctum
        $token = $user->createToken('np_console')->plainTextToken;

        analytics()->track('login', ['method' => 'email_password']);

        return response()->json([
            'ok'           => true,
            'access_token' => $token,
            // opcional: envie também expiração do token se quiser controlar no cliente
        ]);
    }
}
