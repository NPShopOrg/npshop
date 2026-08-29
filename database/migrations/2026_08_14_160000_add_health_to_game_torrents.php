<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saúde do torrent: o catálogo pode estar impecável e o download ainda falhar
 * porque o swarm morreu. Sem medir, a única forma de descobrir é o usuário
 * reclamar que "fica parado em 0%".
 *
 * `peers_connectable` é separado de `peers_known` de propósito: o tracker lista
 * dezenas de peers, mas a maioria está atrás de NAT e não aceita conexão. O que
 * prevê a experiência real é quantos respondem, não quantos são anunciados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_torrents', function (Blueprint $table) {
            $table->timestamp('health_checked_at')->nullable()->index();
            $table->unsignedInteger('seeders')->nullable();
            $table->unsignedInteger('leechers')->nullable();
            $table->unsignedInteger('peers_known')->nullable();
            $table->unsignedInteger('peers_connectable')->nullable();
            $table->unsignedSmallInteger('trackers_ok')->nullable();
            $table->unsignedSmallInteger('trackers_tried')->nullable();
            $table->string('health_note', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('game_torrents', function (Blueprint $table) {
            $table->dropColumn([
                'health_checked_at', 'seeders', 'leechers', 'peers_known',
                'peers_connectable', 'trackers_ok', 'trackers_tried', 'health_note',
            ]);
        });
    }
};
