<?php

namespace App\Console\Commands;

use App\Models\Game;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sanitises the games table to the "one canonical record per titleid" invariant
 * that the single-storage (B2) setup requires.
 *
 *  1. Purge rows previously soft-deleted by the old dedupe.
 *  2. Collapse duplicate titleids: keep the most serveable record and HARD-delete
 *     the redundant rows so they stop bloating the DB and backups. (This also
 *     removes the stale is_active=0 leftovers, since they always lose to their
 *     is_active=1 sibling in the canonical pick.)
 *  3. Normalise legacy /incoming/ URLs to the canonical base path when the
 *     canonical object actually exists in B2.
 *
 * Hard delete is intentional (user wants DB/backup relief). Nothing user-facing
 * is lost: personal libraries key on titleid (user_titles), which is preserved on
 * the surviving record; GameShare is deprecated; the remaining FKs to games.id are
 * CASCADE/SET NULL, so dependents of the removed rows are cleaned up automatically.
 *
 * Run --dry-run first.
 *
 * Usage:
 *   php artisan npshop:sanitize-games [--dry-run] [--provider=b2] [--limit=0]
 */
class NpshopSanitizeGamesCommand extends Command
{
    protected $signature = 'npshop:sanitize-games
        {--dry-run        : Report what would change without writing}
        {--provider=b2    : Only sanitise this storage_provider}
        {--limit=0        : Stop after N titleids (0 = unlimited)}';

    protected $description = 'Collapse duplicate games to one canonical record per titleid (hard delete) and heal drift.';

    private int $softPurged      = 0;
    private int $titlesCollapsed = 0;
    private int $rowsDeleted     = 0;
    private int $urlsNormalized  = 0;

    private string $cdnBase = '';

    public function handle(): int
    {
        $dryRun   = (bool) $this->option('dry-run');
        $provider = strtolower(trim((string) $this->option('provider')));
        $limit    = (int) $this->option('limit');
        $this->cdnBase = nps_cdn_base_url() . '/';

        if ($dryRun) {
            $this->warn('[DRY-RUN] Nenhuma alteração será gravada.');
        }

        $this->purgeSoftDeleted($dryRun);
        $this->collapseDuplicates($provider, $limit, $dryRun);
        $this->normalizeIncomingUrls($provider, $dryRun);

        $this->info(sprintf(
            'Concluído: soft_purgados=%d titles_colapsados=%d linhas_removidas=%d urls_normalizadas=%d',
            $this->softPurged, $this->titlesCollapsed, $this->rowsDeleted, $this->urlsNormalized
        ));
        return self::SUCCESS;
    }

    /** Purge rows previously soft-deleted by the old dedupe so they stop bloating backups. */
    private function purgeSoftDeleted(bool $dryRun): void
    {
        $this->info('── Purgando linhas soft-deleted antigas ────────────────');
        $count = Game::onlyTrashed()->count();
        $this->line("  {$count} linhas soft-deleted.");
        if ($count === 0) {
            return;
        }
        if ($dryRun) {
            $this->line("  [DRY] purgaria {$count} linhas.");
            $this->softPurged += $count;
            return;
        }
        $this->softPurged += Game::onlyTrashed()->forceDelete();
        $this->line("  ✓ purgadas {$count} linhas.");
    }

    private function collapseDuplicates(string $provider, int $limit, bool $dryRun): void
    {
        $this->info('── Colapsando titleids duplicados (hard delete) ────────');

        // Titleids stored clean (verified: no case/whitespace drift), so plain
        // equality uses the titleid index — no UPPER(TRIM()) full scans.
        $dupTitleIds = Game::query()
            ->where('storage_provider', $provider)
            ->whereNotNull('titleid')
            ->where('titleid', '!=', '')
            ->select('titleid', DB::raw('COUNT(*) as cnt'))
            ->groupBy('titleid')
            ->having('cnt', '>', 1)
            ->pluck('titleid');

        $this->line("  {$dupTitleIds->count()} titleids com duplicatas.");

        $processed = 0;
        foreach ($dupTitleIds as $titleId) {
            if ($limit > 0 && $processed >= $limit) {
                break;
            }
            $processed++;

            $rows = Game::query()
                ->where('storage_provider', $provider)
                ->where('titleid', $titleId)
                ->orderBy('id')
                ->get(['id', 'url', 'is_active', 'status']);

            $keep = $this->pickCanonical($rows);
            if (!$keep) {
                continue;
            }
            $keepId = (int) $keep->id;
            $dupIds = $rows->pluck('id')->map(fn ($i) => (int) $i)
                ->filter(fn (int $i) => $i !== $keepId)->values()->all();
            if ($dupIds === []) {
                continue;
            }

            if ($dryRun) {
                $this->line(sprintf('  [DRY] %s  keep=%d  delete=%d',
                    $titleId, $keepId, count($dupIds)));
                $this->titlesCollapsed++;
                $this->rowsDeleted += count($dupIds);
                continue;
            }

            // Hard delete: bypasses SoftDeletes + the model status guard. Libraries
            // key on titleid (preserved on the survivor); FK CASCADE/SET NULL cleans
            // any dependents (deprecated shares, broken_reports, translations...).
            Game::query()->whereIn('id', $dupIds)->forceDelete();

            $this->line(sprintf('  ✓ %s  keep=%d  deleted=%d',
                $titleId, $keepId, count($dupIds)));

            $this->titlesCollapsed++;
            $this->rowsDeleted += count($dupIds);
        }
    }

    /**
     * Canonical = the record most likely to be serveable. Prefer is_active=1 +
     * status=active + a non-/incoming/ URL; tie-break by lowest id (stable, keeps
     * the oldest canonical id so cached client references keep resolving).
     */
    private function pickCanonical($rows): ?object
    {
        return $rows->sort(function ($a, $b) {
            $score = function ($r) {
                $s = 0;
                if ((int) $r->is_active === 1) $s -= 4;
                if ((string) $r->status === 'active') $s -= 2;
                if (stripos((string) $r->url, '/incoming/') === false) $s -= 1;
                return $s;
            };
            $sa = $score($a);
            $sb = $score($b);
            if ($sa !== $sb) {
                return $sa <=> $sb;
            }
            return ((int) $a->id) <=> ((int) $b->id);
        })->first();
    }

    /**
     * Re-point surviving records that still carry a legacy /incoming/ URL to the
     * canonical games/<TID>/base/<TID>.nsp path — but ONLY when that canonical
     * object actually exists in B2 (HEAD 200). Forwarders/homebrew that only live
     * under /incoming/ are left untouched.
     */
    private function normalizeIncomingUrls(string $provider, bool $dryRun): void
    {
        $this->info('── Normalizando URLs /incoming/ → padrão base ──────────');

        $rows = Game::query()
            ->where('storage_provider', $provider)
            ->where('url', 'like', '%/incoming/%')
            ->get(['id', 'titleid', 'url', 'is_active', 'status']);

        $this->line("  {$rows->count()} registros com URL /incoming/.");

        foreach ($rows as $g) {
            $tid = strtoupper(trim((string) $g->titleid));
            if (!preg_match('/^[A-F0-9]{16}$/', $tid)) {
                continue;
            }
            $canonicalKey = "games/{$tid}/base/{$tid}.nsp";
            if (!$this->cdnObjectExists($canonicalKey)) {
                $this->line("    – {$tid}: sem objeto canônico no B2, mantendo /incoming/");
                continue;
            }
            if ($dryRun) {
                $this->line(sprintf('  [DRY] normalize id=%d %s → %s', $g->id, $tid, $canonicalKey));
                $this->urlsNormalized++;
                continue;
            }
            DB::table('games')->where('id', $g->id)->update([
                'url'        => $canonicalKey,
                'filename'   => "{$tid}.nsp",
                'updated_at' => now(),
            ]);
            $this->line(sprintf('  ✓ normalize id=%d %s', $g->id, $tid));
            $this->urlsNormalized++;
        }
    }

    private function cdnObjectExists(string $key): bool
    {
        $ch = curl_init($this->cdnBase . $key);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY         => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 30,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code === 200;
    }
}
