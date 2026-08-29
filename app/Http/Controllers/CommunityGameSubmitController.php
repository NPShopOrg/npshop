<?php

namespace App\Http\Controllers;

use App\Jobs\CommunityGamePipelineJob;
use App\Models\Game;
use Illuminate\Http\Request;

class CommunityGameSubmitController extends Controller
{
    public function submit(Request $request)
    {
        $request->validate([
            'titleid' => ['required', 'string', 'regex:/^[A-Fa-f0-9]{16}$/'],
        ]);

        $titleId = strtoupper(trim($request->input('titleid')));
        $baseId = substr($titleId, 0, 13) . '000';

        $existing = Game::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$baseId])
            ->where('status', 'active')
            ->exists();

        if ($existing) {
            return response()->json([
                'ok' => true,
                'skipped' => true,
                'reason' => 'game_already_exists',
                'titleid' => $baseId,
            ]);
        }

        CommunityGamePipelineJob::dispatch($baseId, $request->user()->id);

        return response()->json([
            'ok' => true,
            'skipped' => false,
            'titleid' => $baseId,
            'message' => 'Jogo enfileirado para importação. Obrigado pela contribuição!',
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_admin' => $user->isSuperAdmin(),
            'plan' => $user->plan,
            'plan_expire_date' => $user->plan_expire_date,
        ]);
    }
}
