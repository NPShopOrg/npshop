<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * has_banner: o objeto site/images/{titleid}.jpg (banner largo) existe no B2?
     * null  = ainda não verificado (comportamento legado — usa banner + fallback JS)
     * true  = existe → usa o banner
     * false = não existe → o resolvedor/model devolvem o ícone direto
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->boolean('has_banner')->nullable()->default(null)->after('banner');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('has_banner');
        });
    }
};
