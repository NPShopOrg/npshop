<?php
// database/migrations/2025_09_25_000002_create_game_dlcs_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('game_dlcs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_id')->constrained('games')->cascadeOnDelete(); // base
            $t->string('program_id', 16)->nullable();    // TitleID do DLC
            $t->string('name')->nullable();
            $t->unsignedBigInteger('size_bytes')->default(0);
            $t->string('md5', 64)->nullable();
            $t->string('drive_file_id', 128);           // games.url hoje
            $t->string('filename', 256)->nullable();
            $t->timestamps();
            $t->unique(['game_id','program_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('game_dlcs'); }
};
