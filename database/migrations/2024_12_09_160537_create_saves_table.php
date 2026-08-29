<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up() {
        Schema::create('saves', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title_id', 32);         // ex: appID
            $t->string('game_name');
            $t->string('slot_name');
            $t->unsignedBigInteger('size_bytes');
            $t->string('sha256', 64);
            $t->string('path');                 // path no filesystem
            $t->timestamps();
        });
    }
    public function down() { Schema::dropIfExists('saves'); }
};

