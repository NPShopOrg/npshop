<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RepairUserTitlesFromSharesCommand extends Command
{
    protected $signature = 'catalog:repair-user-titles
        {--provider=b2 : Filtra por storage_provider (use * para todos)}
        {--chunk=2000 : Tamanho do chunk de IDs de share}
        {--dry-run : Apenas simula sem inserir}
        {--include-accesses : Inclui usuarios de game_share_accesses alem do owner}';

    protected $description = 'Reconstroi vinculos em user_titles a partir de game_shares ativos.';

    public function handle(): int
    {
        $provider = strtolower(trim((string) $this->option('provider')));
        $chunk = max(100, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');
        $includeAccesses = (bool) $this->option('include-accesses');

        $baseQuery = DB::table('game_shares as gs')
            ->join('games as g', 'g.id', '=', 'gs.game_id')
            ->where('gs.is_active', 1)
            ->where('g.status', 'active')
            ->whereNull('g.deleted_at')
            ->whereRaw("TRIM(COALESCE(g.titleid, '')) <> ''");

        if ($provider !== '' && $provider !== '*') {
            $baseQuery->whereRaw('LOWER(TRIM(COALESCE(g.storage_provider, ""))) = ?', [$provider]);
        }

        $shareIds = (clone $baseQuery)->distinct()->orderBy('gs.id')->pluck('gs.id');
        $totalShares = $shareIds->count();

        $this->info(sprintf(
            'Reparo user_titles: shares=%d provider=%s dry_run=%s include_accesses=%s',
            $totalShares,
            $provider === '' ? '(none)' : $provider,
            $dryRun ? '1' : '0',
            $includeAccesses ? '1' : '0'
        ));

        $insertCandidates = 0;
        $inserted = 0;

        foreach ($shareIds->chunk($chunk) as $idsChunk) {
            $chunkIds = $idsChunk->values()->all();
            if (empty($chunkIds)) {
                continue;
            }

            $ownerRows = DB::table('game_shares as gs')
                ->join('games as g', 'g.id', '=', 'gs.game_id')
                ->leftJoin('user_titles as ut', function ($join) {
                    $join->on('ut.user_id', '=', 'gs.owner_id')
                        ->whereRaw('UPPER(TRIM(ut.titleid)) = UPPER(TRIM(g.titleid))');
                })
                ->whereIn('gs.id', $chunkIds)
                ->where('gs.is_active', 1)
                ->where('g.status', 'active')
                ->whereNull('g.deleted_at')
                ->whereNull('ut.id')
                ->selectRaw('gs.owner_id as user_id, UPPER(TRIM(g.titleid)) as titleid, gs.id as source_share_id')
                ->get();

            $accessRows = collect();
            if ($includeAccesses) {
                $accessRows = DB::table('game_share_accesses as gsa')
                    ->join('game_shares as gs', 'gs.id', '=', 'gsa.share_id')
                    ->join('games as g', 'g.id', '=', 'gs.game_id')
                    ->leftJoin('user_titles as ut', function ($join) {
                        $join->on('ut.user_id', '=', 'gsa.user_id')
                            ->whereRaw('UPPER(TRIM(ut.titleid)) = UPPER(TRIM(g.titleid))');
                    })
                    ->whereIn('gs.id', $chunkIds)
                    ->where('gs.is_active', 1)
                    ->where('g.status', 'active')
                    ->whereNull('g.deleted_at')
                    ->whereNull('ut.id')
                    ->selectRaw('gsa.user_id as user_id, UPPER(TRIM(g.titleid)) as titleid, gs.id as source_share_id')
                    ->distinct()
                    ->get();
            }

            $rows = $ownerRows
                ->concat($accessRows)
                ->unique(fn ($row) => $row->user_id . '|' . $row->titleid)
                ->values();

            $insertCandidates += $rows->count();

            if ($dryRun || $rows->isEmpty()) {
                continue;
            }

            $payload = $rows->map(fn ($row) => [
                'user_id' => (int) $row->user_id,
                'titleid' => (string) $row->titleid,
                'source_share_id' => (int) $row->source_share_id,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();

            $inserted += DB::table('user_titles')->insertOrIgnore($payload);
        }

        $this->info(json_encode([
            'shares_scanned' => $totalShares,
            'insert_candidates' => $insertCandidates,
            'inserted' => $dryRun ? 0 : $inserted,
            'dry_run' => $dryRun,
            'include_accesses' => $includeAccesses,
            'provider' => $provider,
        ], JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}

