<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca quando o jogo (base) foi convertido pro formato v3 (chunkado) —
 * i.e., quando existe games/<titleid>/base/manifest.json. Popa via
 * nps:sync-chunked-flag e sinaliza "Convertido" na biblioteca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->timestamp('chunked_at')->nullable()->index()->after('storage_provider');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('chunked_at');
        });
    }
};
