<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\TitledbEntry;
use App\Models\UserPushNotification;
use App\Models\Wishlist;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class WishlistNotifyAvailableCommand extends Command
{
    protected $signature = 'wishlist:notify-available {--limit=500 : Máximo de notificações por execução} {--dry-run : Só mostra o que faria}';

    protected $description = 'Notifica usuários quando um título da lista de desejos entra na biblioteca';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $dry = (bool) $this->option('dry-run');

        // Wishlist rows ainda não notificados cujo titleid já está visível na biblioteca.
        $pending = Wishlist::query()
            ->whereNull('available_notified_at')
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('games')
                    ->whereColumn(DB::raw('LOWER(games.titleid)'), DB::raw('LOWER(wishlists.titleid)'))
                    ->where('games.status', 'active')
                    ->where('games.is_active', 1)
                    ->whereNull('games.deleted_at');
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($pending->isEmpty()) {
            $this->info('Nada a notificar.');
            return self::SUCCESS;
        }

        // Resolve título/rota por titleid (uma vez por titleid distinto).
        $titleIds = $pending->pluck('titleid')->map(fn ($t) => strtolower(trim((string) $t)))->unique();

        $games = Game::query()->visible()
            ->whereIn(DB::raw('LOWER(titleid)'), $titleIds->all())
            ->get(['titleid', 'title'])
            ->keyBy(fn ($g) => strtolower(trim((string) $g->titleid)));

        $names = TitledbEntry::query()
            ->whereIn(DB::raw('LOWER(titleid)'), $titleIds->all())
            ->pluck('title', 'titleid')
            ->mapWithKeys(fn ($title, $tid) => [strtolower(trim((string) $tid)) => $title]);

        $sent = 0;

        foreach ($pending as $row) {
            $tid = strtolower(trim((string) $row->titleid));
            $game = $games->get($tid);
            $name = ($game->title ?? null) ?: ($names->get($tid) ?: strtoupper($tid));

            if ($dry) {
                $this->line(sprintf('[dry] user=%d titleid=%s "%s"', $row->user_id, $tid, $name));
                $sent++;
                continue;
            }

            DB::transaction(function () use ($row, $tid, $name) {
                UserPushNotification::query()->create([
                    'user_id' => $row->user_id,
                    'created_by' => null,
                    'type' => 'system',
                    'title' => 'Um jogo da sua lista de desejos chegou!',
                    'message' => sprintf('"%s" já está disponível na biblioteca. Bom jogo!', $name),
                    'action_url' => route('shares.community.show', ['titleId' => $tid], false),
                    'payload' => [
                        'context' => 'wishlist_available',
                        'titleid' => $tid,
                    ],
                    'is_read' => false,
                    'read_at' => null,
                    'expires_at' => null,
                ]);

                $row->forceFill(['available_notified_at' => now()])->save();
            });

            $sent++;
        }

        $this->info(($dry ? '[dry-run] ' : '') . "Notificações: {$sent}");

        return self::SUCCESS;
    }
}
