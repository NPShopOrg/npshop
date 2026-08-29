<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NPHome Fase 3.2 — coleção versionada por snapshot + identidade por Encryption Constant.
 * - home_stages: 1 linha por SAVE importado (um snapshot datado). O user tem histórico,
 *   não só o último save.
 * - home_pokemon vira occurrence POR STAGE (stage_id) e ganha `ec`/`pid` para casar o
 *   MESMO indivíduo entre stages (timeline: level/evolução/box no tempo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_stages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->uuid('source_save_id')->nullable();   // saves.id de origem
            $t->string('title_id', 16);
            $t->string('format', 8)->default('pk8');
            $t->timestamp('taken_at')->nullable();    // data do save (save_timestamp/created_at)
            $t->char('source_sha256', 64)->nullable();
            $t->unsignedInteger('mon_count')->default(0);
            $t->timestamps();
            $t->unique(['user_id', 'source_save_id']); // não re-importa o mesmo save
            $t->index(['user_id', 'title_id']);
        });

        Schema::table('home_pokemon', function (Blueprint $t) {
            $t->unsignedBigInteger('stage_id')->nullable()->after('user_id')->index();
            $t->string('ec', 8)->nullable()->after('origin_titleid');   // encryption constant (hex) = identidade
            $t->string('pid', 8)->nullable()->after('ec');              // personality value (hex) = desempate
        });

        // sha256 deixa de ser único por user (o mesmo mon pode aparecer em vários stages).
        Schema::table('home_pokemon', function (Blueprint $t) {
            $t->dropUnique('home_pokemon_user_id_sha256_unique');
        });

        Schema::table('home_pokemon', function (Blueprint $t) {
            $t->index(['user_id', 'ec']);                 // timeline do indivíduo
            $t->unique(['stage_id', 'box', 'slot']);      // 1 mon por slot por snapshot
        });
    }

    public function down(): void
    {
        Schema::table('home_pokemon', function (Blueprint $t) {
            $t->dropUnique(['stage_id', 'box', 'slot']);
            $t->dropIndex(['user_id', 'ec']);
            $t->dropColumn(['stage_id', 'ec', 'pid']);
        });
        Schema::table('home_pokemon', function (Blueprint $t) {
            $t->unique(['user_id', 'sha256']);
        });
        Schema::dropIfExists('home_stages');
    }
};
