<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Game;
use App\Models\User;
use App\Services\Storage\B2StorageProvider;

class SyncGameAssets extends Command
{
    protected $signature = 'games:sync-assets
        {--titleid= : Sincroniza apenas um TITLEID}
        {--dry-run : Não salva nada, só mostra o que faria}';

    protected $description = 'Alinha imagens do banco com o que realmente existe no B2';

    private B2StorageProvider $b2;
    private User $user;

    public function handle(): int
    {
        $this->b2 = app(B2StorageProvider::class);
        $this->user = new User();

        $titleidOpt = strtoupper(trim((string)$this->option('titleid')));
        $dryRun = (bool)$this->option('dry-run');

        if ($titleidOpt) {
            $game = Game::where('titleid', $titleidOpt)->first();

            if (!$game) {
                $this->error("TITLEID não encontrado");
                return self::FAILURE;
            }

            $this->syncOne($game, $dryRun);
            return self::SUCCESS;
        }

        Game::select('id', 'titleid', 'banner', 'image')
            ->whereNotNull('titleid')
            ->orderBy('id')
            ->chunk(500, function ($games) use ($dryRun) {
                foreach ($games as $game) {
                    $this->syncOne($game, $dryRun);
                }
            });

        $this->info("✔ Sync concluído");
        return self::SUCCESS;
    }

    private function syncOne(Game $game, bool $dryRun): void
    {
        $titleid = strtoupper(trim($game->titleid));

        if ($titleid === '') return;

        $bannerRel = "site/images/{$titleid}.jpg";
        $iconRel   = "site/images/{$titleid}_icon.jpg";

        $updates = [];

        // =====================
        // BANNER
        // =====================
        $bannerExists = $this->b2->fileExists($this->user, $bannerRel);

        if ($bannerExists) {
            if ($game->banner !== $bannerRel) {
                $updates['banner'] = $bannerRel;
            }
        }

        // =====================
        // ICON
        // =====================
        $iconExists = $this->b2->fileExists($this->user, $iconRel);

        if ($iconExists) {
            if ($game->image !== $iconRel) {
                $updates['image'] = $iconRel;
            }
        }

        // =====================
        // APPLY
        // =====================
        if (!empty($updates)) {

            if ($dryRun) {
                $this->line("~ {$titleid} → " . json_encode($updates));
                return;
            }

            $game->update($updates);

            $this->line("✔ {$titleid} atualizado");
        }
    }
}