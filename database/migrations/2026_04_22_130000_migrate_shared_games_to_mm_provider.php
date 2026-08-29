<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $sharedRows = DB::table('games')
            ->join('game_shares', 'game_shares.game_id', '=', 'games.id')
            ->where('game_shares.is_active', true)
            ->select('games.id', 'games.titleid')
            ->distinct()
            ->get();

        if ($sharedRows->isEmpty()) {
            return;
        }

        $gameIds = $sharedRows->pluck('id')->filter()->unique()->values()->all();
        $titleIds = $sharedRows
            ->pluck('titleid')
            ->map(fn ($value) => strtoupper(trim((string) $value)))
            ->filter(fn ($value) => $value !== '')
            ->unique()
            ->values()
            ->all();

        if (!empty($gameIds)) {
            DB::table('games')
                ->whereIn('id', $gameIds)
                ->update([
                    'storage_provider' => 'mm',
                    'updated_at' => now(),
                ]);
        }

        if (!empty($titleIds)) {
            DB::table('game_updates')
                ->whereIn('base_title_id', $titleIds)
                ->update([
                    'storage_provider' => 'mm',
                    'updated_at' => now(),
                ]);

            DB::table('game_dlcs')
                ->whereIn('base_title_id', $titleIds)
                ->update([
                    'storage_provider' => 'mm',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Migração de dados intencionalmente sem rollback automático.
    }
};
