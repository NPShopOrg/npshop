<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Models\Save;
use App\Services\Social\ActivityRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Popula o feed de atividade (activity_events) a partir do histórico existente:
 * posts, adições à biblioteca e saves com progresso. Idempotente (dedupe_key).
 */
class ActivityBackfillCommand extends Command
{
    protected $signature = 'activity:backfill {--limit=0 : Limita o nº de saves processados (0 = todos)}';

    protected $description = 'Gera eventos do feed social a partir de posts, biblioteca e saves já existentes.';

    public function handle(ActivityRecorder $recorder): int
    {
        $posts = 0;
        Post::query()->where('is_public', true)->chunkById(500, function ($rows) use ($recorder, &$posts) {
            foreach ($rows as $post) {
                $recorder->recordPost($post);
                $posts++;
            }
        });
        $this->info("Posts: {$posts}");

        $library = 0;
        DB::table('user_titles')->orderBy('id')->chunk(1000, function ($rows) use ($recorder, &$library) {
            $tids = collect($rows)->pluck('titleid')->map(fn ($t) => strtoupper(trim((string) $t)))->unique()->all();
            $names = DB::table('games')
                ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $tids)
                ->selectRaw('UPPER(TRIM(titleid)) as tid, MAX(title) as title')
                ->groupBy('tid')
                ->pluck('title', 'tid');
            foreach ($rows as $row) {
                $tid = strtoupper(trim((string) $row->titleid));
                $recorder->recordLibrary((int) $row->user_id, $tid, (string) ($names[$tid] ?? ''));
                $library++;
            }
        });
        $this->info("Biblioteca: {$library}");

        $limit = (int) $this->option('limit');
        $seen = [];
        $saves = 0;
        $query = Save::query()->whereNotNull('progress_percent')->orderByDesc('save_timestamp');
        foreach ($query->cursor() as $save) {
            $key = ((int) $save->user_id) . ':' . strtoupper(trim((string) $save->title_id));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $recorder->syncSave($save);
            $saves++;
            if ($limit > 0 && $saves >= $limit) {
                break;
            }
        }
        $this->info("Saves (títulos): {$saves}");

        $this->info('Backfill concluído.');

        return self::SUCCESS;
    }
}
