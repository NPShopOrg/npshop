<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pokédex REAL: cada stage guarda o conjunto de espécies CAPTURADAS lido do bloco Zukan
 * do save (não só o que está na box). Assim o "registrado" reflete a Pokédex de verdade
 * (inclui evoluídos/liberados), em vez de inferir por linha evolutiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_stages', function (Blueprint $t) {
            $t->json('caught_json')->nullable()->after('mon_count'); // national dex nums capturados
        });
    }

    public function down(): void
    {
        Schema::table('home_stages', function (Blueprint $t) {
            $t->dropColumn('caught_json');
        });
    }
};
