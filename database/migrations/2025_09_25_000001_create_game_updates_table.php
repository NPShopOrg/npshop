<?php
// database/migrations/2025_09_25_000001_create_game_updates_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('game_updates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_id')->constrained('games')->cascadeOnDelete(); // base
            $t->string('program_id', 16)->nullable();   // TitleID do update (se quiser guardar)
            $t->unsignedBigInteger('version_int')->index(); // ex.: 65536
            $t->string('version', 32)->nullable();      // ex.: "[v65536]" ou "v131072"
            $t->unsignedBigInteger('size_bytes')->default(0);
            $t->string('md5', 64)->nullable();
            $t->string('drive_file_id', 128);          // games.url hoje
            $t->string('filename', 256)->nullable();
            $t->timestamps();
            $t->unique(['game_id','version_int']);
        });
    }
    public function down(): void { Schema::dropIfExists('game_updates'); }
};
