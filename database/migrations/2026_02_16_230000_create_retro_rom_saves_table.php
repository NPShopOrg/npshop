<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retro_rom_saves', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('device_id', 64)->index();
            $table->string('game_key', 128)->index();
            $table->string('core', 64)->nullable()->index();
            $table->string('slot_name', 128)->default('default')->index();
            $table->string('kind', 16)->default('savefile')->index(); // savefile|state
            $table->string('storage_provider', 32)->default('local');
            $table->string('path', 512);
            $table->string('filename', 255);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('checksum_sha256', 64)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'game_key', 'kind', 'slot_name'], 'retro_rom_saves_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retro_rom_saves');
    }
};

