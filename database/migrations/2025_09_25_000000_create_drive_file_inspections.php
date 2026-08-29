<?php
// database/migrations/2025_09_25_000001_create_game_updates_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('drive_file_inspections', function (Blueprint $t) {
            $t->id();
            $t->string('drive_file_id')->index();
            $t->string('md5')->nullable()->index();
            $t->unsignedBigInteger('size_bytes')->default(0);
            $t->json('result')->nullable();  // { meta_type, titleid, application_id, version, _rominfo? }
            $t->string('status')->default('ok'); // ok|error
            $t->text('error_msg')->nullable();
            $t->timestamp('inspected_at')->nullable();
            $t->timestamps();
            $t->unique(['drive_file_id','md5']);
        });

    }
    public function down(): void { Schema::dropIfExists('drive_file_inspections'); }
};
