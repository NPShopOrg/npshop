<?php

namespace App\Services\Social;

use App\Models\ActivityEvent;
use App\Models\ActivityReaction;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Lê o feed de atividade social do hub a partir de activity_events (eventos
 * persistidos pelos produtores: posts, biblioteca, conquistas, progresso),
 * dos perfis que o usuário segue (mais ele mesmo), com contagem de reações.
 */
class SocialActivityService
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public function feedFor(User $user, int $limit = 25, int $offset = 0): array
    {
        $followIds = $user->following()->pluck('user_id')->map(fn ($i) => (int) $i)->all();
        $muted = method_exists($user, 'mutes')
            ? $user->mutes()->pluck('muted_user_id')->map(fn ($i) => (int) $i)->all()
            : [];

        $actorIds = array_values(array_diff(
            array_unique(array_merge($followIds, [(int) $user->id])),
            $muted
        ));
        if (empty($actorIds)) {
            return [];
        }

        $events = ActivityEvent::query()
            ->with('user')
            ->withCount('reactions')
            ->whereIn('user_id', $actorIds)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset(max(0, $offset))
            ->limit($limit)
            ->get();

        if ($events->isEmpty()) {
            return [];
        }

        $reacted = ActivityReaction::query()
            ->where('user_id', (int) $user->id)
            ->whereIn('activity_event_id', $events->pluck('id')->all())
            ->pluck('reaction', 'activity_event_id');

        $online = \App\Support\Presence::onlineMap($events->pluck('user_id')->all());

        return $events->map(fn (ActivityEvent $e) => $this->normalize($e, $reacted[$e->id] ?? null, $online[$e->user_id] ?? false))->all();
    }

    /**
     * Atividade própria de um usuário (para o perfil), sem escopo de follows.
     *
     * @return array<int,array<string,mixed>>
     */
    public function forActor(User $actor, int $limit = 12): array
    {
        $events = ActivityEvent::query()
            ->with('user')
            ->withCount('reactions')
            ->where('user_id', (int) $actor->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        if ($events->isEmpty()) {
            return [];
        }

        $viewer = auth()->user();
        $reacted = $viewer
            ? ActivityReaction::query()
                ->where('user_id', (int) $viewer->id)
                ->whereIn('activity_event_id', $events->pluck('id')->all())
                ->pluck('reaction', 'activity_event_id')
            : collect();

        $online = \App\Support\Presence::onlineMap($events->pluck('user_id')->all());

        return $events->map(fn (ActivityEvent $e) => $this->normalize($e, $reacted[$e->id] ?? null, $online[$e->user_id] ?? false))->all();
    }

    /**
     * Núcleo puro: ordena por recência e corta.
     *
     * @param array<int,array<string,mixed>> $events
     * @return array<int,array<string,mixed>>
     */
    public function rankAndSlice(array $events, int $limit): array
    {
        usort($events, fn ($a, $b) => ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0));

        return array_slice($events, 0, max(0, $limit));
    }

    /**
     * Escolhe a conquista de maior destaque (puro). Reusado pelos produtores.
     *
     * @param array<int,array<string,mixed>> $earned
     * @return array<string,mixed>|null
     */
    public function pickHeadlineAchievement(array $earned): ?array
    {
        if (empty($earned)) {
            return null;
        }

        $tierRank = ['platinum' => 4, 'gold' => 3, 'silver' => 2, 'bronze' => 1];
        usort($earned, function ($a, $b) use ($tierRank) {
            $aZ = ($a['id'] ?? '') === 'completion_100' ? 1 : 0;
            $bZ = ($b['id'] ?? '') === 'completion_100' ? 1 : 0;
            if ($aZ !== $bZ) {
                return $bZ <=> $aZ;
            }

            return ($tierRank[$b['tier'] ?? 'bronze'] ?? 0) <=> ($tierRank[$a['tier'] ?? 'bronze'] ?? 0);
        });

        return $earned[0];
    }

    /**
     * @return array<string,mixed>
     */
    private function normalize(ActivityEvent $e, ?string $viewerReaction, bool $online = false): array
    {
        $actor = $e->user;
        $game = trim((string) ($e->meta['game_title'] ?? ''));

        return [
            'id' => (int) $e->id,
            'type' => (string) $e->type,
            'ts' => $e->created_at?->getTimestamp() ?? 0,
            'at' => $e->created_at,
            'actor' => [
                'id' => (int) ($actor->id ?? 0),
                'name' => trim((string) ($actor->name ?? '')) ?: __('Jogador'),
                'avatar' => $actor->avatar_url ?? null,
                'url' => isset($actor->id) ? route('player.profile', $actor->id) : null,
                'online' => $online,
            ],
            'icon' => (string) $e->icon,
            'text' => (string) $e->headline,
            'game' => $game !== '' ? ['title' => $game, 'title_id' => $e->title_id] : null,
            'link' => $this->link($e),
            'reactions_count' => (int) ($e->reactions_count ?? 0),
            'viewer_reaction' => $viewerReaction,
        ];
    }

    private function link(ActivityEvent $e): string
    {
        if ($e->type === 'post' && $e->ref_id && Route::has('posts.show')) {
            return route('posts.show', $e->ref_id);
        }
        if ($e->title_id && Route::has('save.show')) {
            return route('save.show', $e->title_id);
        }

        return Route::has('save.index') ? route('save.index') : url('/');
    }
}
