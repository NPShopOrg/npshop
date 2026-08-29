<?php

namespace App\Http\Controllers;

use App\Models\ActivityEvent;
use App\Models\ActivityReaction;
use App\Models\Post;
use App\Services\Social\SocialActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class ActivityController extends Controller
{
    /**
     * Board social dedicado: Notícias (avisos) + Atividade dos amigos.
     * Tira essa poluição do hub da Home e dá uma tela própria (/community/social).
     */
    public function board(Request $request, SocialActivityService $service)
    {
        $user = $request->user();

        $announcementPosts = collect();
        try {
            if (Schema::hasTable('posts')) {
                $announcementPosts = Post::query()
                    ->with('user:id,name')
                    ->where('is_announcement', true)
                    ->where(function ($q) use ($user) {
                        $q->where('is_public', true)
                            ->orWhere('user_id', $user->id);
                    })
                    ->latest('created_at')
                    ->limit(6)
                    ->get(['id', 'user_id', 'title', 'body', 'created_at']);
            }
        } catch (\Throwable $e) {
            report($e);
            $announcementPosts = collect();
        }

        $socialFeed = $service->feedFor($user, 25);

        return view('social.index', compact('announcementPosts', 'socialFeed'));
    }

    /**
     * Página do feed (scroll infinito): devolve HTML dos próximos itens.
     */
    public function feed(Request $request, SocialActivityService $service)
    {
        $offset = max(0, (int) $request->query('offset', 0));
        $limit = 15;

        $events = $service->feedFor($request->user(), $limit, $offset);

        $html = '';
        foreach ($events as $e) {
            $html .= view('home.partials.activity_item', ['e' => $e])->render();
        }

        return response()->json([
            'html' => $html,
            'count' => count($events),
            'limit' => $limit,
        ]);
    }

    /**
     * Aplica/alterna a reação do usuário num evento do feed.
     * - mesma reação → remove; reação diferente → troca; nenhuma → cria.
     */
    public function toggleReaction(Request $request, ActivityEvent $event)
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

        $viewerReaction = null;
        if ($existing && $existing->reaction === $type) {
            $existing->delete();
        } elseif ($existing) {
            $existing->update(['reaction' => $type]);
            $viewerReaction = $type;
        } else {
            ActivityReaction::create([
                'activity_event_id' => $event->id,
                'user_id' => $userId,
                'reaction' => $type,
            ]);
            $viewerReaction = $type;
        }

        return response()->json([
            'viewer_reaction' => $viewerReaction,
            'count' => (int) $event->reactions()->count(),
            'breakdown' => $event->reactions()
                ->selectRaw('reaction, COUNT(*) as c')
                ->groupBy('reaction')
                ->pluck('c', 'reaction'),
        ]);
    }
}
