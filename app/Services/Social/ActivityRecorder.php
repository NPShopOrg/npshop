<?php

namespace App\Services\Social;

use App\Models\ActivityEvent;
use App\Models\Post;
use App\Models\Save;
use App\Services\Saves\SaveAchievementAggregator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Registra eventos no feed de atividade (idempotente por dedupe_key).
 * Nunca lança: falha de registro não pode quebrar o fluxo que a originou.
 */
class ActivityRecorder
{
    public function __construct(private SaveAchievementAggregator $aggregator)
    {
    }

    public function recordPost(Post $post): void
    {
        $this->safe(function () use ($post) {
            if (!(bool) ($post->is_public ?? true)) {
                return;
            }
            $text = trim(strip_tags((string) ($post->body ?? $post->title ?? '')));
            $text = $text !== '' ? Str::limit($text, 140) : 'publicou no mural';

            ActivityEvent::updateOrCreate(
                ['dedupe_key' => 'post:' . $post->id],
                [
                    'user_id' => (int) $post->user_id,
                    'type' => 'post',
                    'ref_id' => (int) $post->id,
                    'headline' => $text,
                    'icon' => 'bi-chat-left-text-fill',
                    'meta' => [],
                ]
            );
        });
    }

    public function recordLibrary(int $userId, string $titleId, ?string $gameName = null): void
    {
        $this->safe(function () use ($userId, $titleId, $gameName) {
            $tid = strtoupper(trim($titleId));
            if ($tid === '') {
                return;
            }
            $game = trim((string) $gameName) ?: $tid;

            ActivityEvent::updateOrCreate(
                ['dedupe_key' => "library:{$userId}:{$tid}"],
                [
                    'user_id' => $userId,
                    'type' => 'library',
                    'title_id' => $tid,
                    'headline' => 'adicionou à biblioteca',
                    'icon' => 'bi-plus-circle-fill',
                    'meta' => ['game_title' => $game],
                ]
            );
        });
    }

    /**
     * Deriva conquistas notáveis e progresso de um save recém-analisado.
     */
    public function syncSave(Save $save): void
    {
        $this->safe(function () use ($save) {
            $userId = (int) $save->user_id;
            $tid = strtoupper(trim((string) $save->title_id));
            if ($userId <= 0 || $tid === '') {
                return;
            }

            $rows = Save::query()->where('user_id', $userId)->where('title_id', $tid)->get();
            $result = $this->aggregator->forTitle($rows);
            $context = $result['context'];
            $game = trim((string) ($save->game_name ?? '')) ?: $tid;
            $earned = $result['achievements']['earned'] ?? [];

            foreach ($this->feedWorthy($earned) as $ach) {
                ActivityEvent::firstOrCreate(
                    ['dedupe_key' => "ach:{$userId}:{$tid}:{$ach['id']}"],
                    [
                        'user_id' => $userId,
                        'type' => 'achievement',
                        'title_id' => $tid,
                        'headline' => 'conquistou “' . ($ach['title'] ?? '') . '”',
                        'icon' => $ach['icon'] ?? 'bi-trophy-fill',
                        'meta' => ['game_title' => $game, 'tier' => $ach['tier'] ?? 'bronze'],
                    ]
                );
            }

            $progress = $context['progress_percent'];
            if ($progress !== null) {
                $this->recordProgress($userId, $tid, $game, (int) $progress);
            }
        });
    }

    private function recordProgress(int $userId, string $tid, string $game, int $percent): void
    {
        $key = "progress:{$userId}:{$tid}";
        $existing = ActivityEvent::where('dedupe_key', $key)->first();

        // Só registra/atualiza (e ressurge no feed) quando o progresso avança.
        if ($existing && (int) ($existing->meta['percent'] ?? -1) >= $percent) {
            return;
        }

        $values = [
            'user_id' => $userId,
            'type' => 'progress',
            'title_id' => $tid,
            'headline' => "chegou a {$percent}% de progresso",
            'icon' => 'bi-graph-up-arrow',
            'meta' => ['game_title' => $game, 'percent' => $percent],
        ];

        if ($existing) {
            $existing->fill($values);
            $existing->created_at = now(); // ressurge como atividade fresca
            $existing->save();
        } else {
            ActivityEvent::create(['dedupe_key' => $key] + $values);
        }
    }

    /**
     * Seleciona conquistas que valem virar evento social: a maior de conclusão
     * + maestria (curadas) + leitura profunda. Ignora engajamento/coleção.
     *
     * @param array<int,array<string,mixed>> $earned
     * @return array<int,array<string,mixed>>
     */
    private function feedWorthy(array $earned): array
    {
        $out = [];
        $tierRank = ['platinum' => 4, 'gold' => 3, 'silver' => 2, 'bronze' => 1];

        $completion = array_filter($earned, fn ($a) => ($a['group'] ?? '') === 'completion');
        if (!empty($completion)) {
            usort($completion, fn ($a, $b) => ($tierRank[$b['tier'] ?? ''] ?? 0) <=> ($tierRank[$a['tier'] ?? ''] ?? 0));
            $out[] = $completion[0];
        }

        foreach ($earned as $a) {
            if (in_array(($a['group'] ?? ''), ['mastery', 'reading'], true)) {
                $out[] = $a;
            }
        }

        return $out;
    }

    private function safe(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
