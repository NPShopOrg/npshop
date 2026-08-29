<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ActivityEvent;
use App\Models\ActivityReaction;
use App\Services\Social\SocialActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FeedController extends ApiController
{
    /** Feed de atividade social (de quem o usuário segue). */
    public function index(Request $request, SocialActivityService $social)
    {
        $offset = max(0, (int) $request->query('offset', 0));
        $events = $social->feedFor($request->user(), 20, $offset);

        $data = array_map(fn ($e) => [
            'id' => $e['id'] ?? null,
            'type' => $e['type'] ?? 'post',
            'text' => $e['text'] ?? '',
            'icon' => $e['icon'] ?? null,
            'actor' => [
                'id' => $e['actor']['id'] ?? 0,
                'name' => $e['actor']['name'] ?? 'Jogador',
                'avatar_url' => $e['actor']['avatar'] ?? null,
                'online' => $e['actor']['online'] ?? false,
            ],
            'game' => $e['game']['title'] ?? null,
            'at' => optional($e['at'] ?? null)?->toIso8601String(),
            'reactions_count' => $e['reactions_count'] ?? 0,
            'viewer_reaction' => $e['viewer_reaction'] ?? null,
        ], $events);

        return response()->json(['ok' => true, 'offset' => $offset, 'data' => $data]);
    }

    /** Aplica/alterna reação tipada num evento. */
    public function react(Request $request, ActivityEvent $event)
    {
        $type = (string) $request->input('type', 'like');
        if (!ActivityReaction::isValidType($type)) {
            $type = 'like';
        }
        $userId = (int) Auth::id();

        $existing = ActivityReaction::query()
            ->where('activity_event_id', $event->id)
            ->where('user_id', $userId)
            ->first();

        $viewer = null;
        if ($existing && $existing->reaction === $type) {
            $existing->delete();
        } elseif ($existing) {
            $existing->update(['reaction' => $type]);
            $viewer = $type;
        } else {
            ActivityReaction::create([
                'activity_event_id' => $event->id,
                'user_id' => $userId,
                'reaction' => $type,
            ]);
            $viewer = $type;
        }

        return response()->json([
            'ok' => true,
            'viewer_reaction' => $viewer,
            'count' => (int) $event->reactions()->count(),
        ]);
    }
}
