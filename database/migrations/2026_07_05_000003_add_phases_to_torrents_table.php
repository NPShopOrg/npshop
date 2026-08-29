<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status por fase do pipeline de torrent (download / conversão / upload /
 * biblioteca / chunk). Cada fase guarda {state, progress, message, at}, o que
 * substitui o modelo antigo (status único + error) por observabilidade real e
 * permite sucesso parcial (uma fase falha sem derrubar o torrent inteiro).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('torrents', function (Blueprint $table) {
            $table->json('phases')->nullable()->after('chunk_status');
        });
    }

    public function down(): void
    {
        Schema::table('torrents', function (Blueprint $table) {
            $table->dropColumn('phases');
        });
    }
};
