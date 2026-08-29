<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Criar novo PIVOT por titleid
        Schema::create('user_titles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('titleid', 16);
            $table->unsignedBigInteger('source_share_id')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('source_share_id')->references('id')->on('game_shares')->nullOnDelete();

            $table->index(['user_id', 'titleid']);
            $table->unique(['user_id', 'titleid']);
            $table->index('titleid');
        });

        // Tentar portar antigos dados de user_library_games caso a tabela ainda exista fisicamente no banco do usuário
        if (Schema::hasTable('user_library_games')) {
            $legacyQuery = DB::table('user_library_games as ul')
                ->join('games', 'ul.game_id', '=', 'games.id')
                ->whereNotNull('games.titleid')
                ->whereRaw("TRIM(games.titleid) != ''")
                ->select([
                    'ul.user_id',
                    DB::raw('UPPER(TRIM(games.titleid)) as titleid'),
                    'ul.source_share_id',
                    'ul.created_at',
                    'ul.updated_at'
                ])
                ->get();

            $inserts = [];
            foreach ($legacyQuery as $row) {
                $inserts[$row->user_id . '_' . $row->titleid] = [
                    'user_id' => $row->user_id,
                    'titleid' => $row->titleid,
                    'source_share_id' => $row->source_share_id,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ];
            }

            if (!empty($inserts)) {
                DB::table('user_titles')->insertOrIgnore(array_values($inserts));
            }
        }

        // 2. Limpar coluna obsoleta/redundante de Type (ex: a tabela `games` sempre guarda jogo base ou tem titleid padronizado)
        if (Schema::hasTable('games') && Schema::hasColumn('games', 'type')) {
            Schema::table('games', function (Blueprint $table) {
                $table->dropColumn('type');
            });
        }
        
        // Colunas de clones baseados no ID podiam possuir original_id
        if (Schema::hasTable('games') && Schema::hasColumn('games', 'original_id')) {
            Schema::table('games', function (Blueprint $table) {
                $table->dropColumn('original_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('games') && !Schema::hasColumn('games', 'type')) {
            Schema::table('games', function (Blueprint $table) {
                $table->string('type', 16)->nullable()->after('titleid');
            });
        }

        Schema::dropIfExists('user_titles');
    }
};
