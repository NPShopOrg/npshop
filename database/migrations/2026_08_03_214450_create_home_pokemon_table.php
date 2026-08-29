<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// NPHome: boxes de Pokémon por-usuário (índice; os bytes do mon ficam no B2).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_pokemon', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedSmallInteger('box')->default(0);
            $t->unsignedSmallInteger('slot')->default(0);
            $t->string('format', 8)->default('PK8');       // PK8/PK9/OHPKM...
            $t->string('origin_titleid', 16)->nullable();  // save de origem
            $t->unsignedInteger('dex_num')->default(0);
            $t->unsignedSmallInteger('forme_num')->default(0);
            $t->string('nickname', 64)->nullable();
            $t->unsignedSmallInteger('level')->nullable();
            $t->boolean('is_shiny')->default(false);
            $t->unsignedTinyInteger('gender')->nullable();
            $t->string('b2_key', 255);                     // record cru (cifrado, self-contido) no B2
            $t->char('sha256', 64)->index();               // dedupe por conteúdo
            $t->timestamps();
            $t->unique(['user_id', 'sha256']);             // não duplica o mesmo mon no Home do user
        });
    }

    public function down(): void { Schema::dropIfExists('home_pokemon'); }
};
