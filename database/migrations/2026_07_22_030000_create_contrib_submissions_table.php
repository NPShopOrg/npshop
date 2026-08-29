<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('contrib_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->index();
            $t->string('titleid', 16)->index();
            $t->string('content_type', 8);              // base|update|dlc
            $t->unsignedBigInteger('version_int')->default(0);
            $t->string('content_meta_type')->nullable();
            $t->unsignedBigInteger('size_bytes')->default(0);
            $t->string('source_filename')->nullable();
            $t->string('status', 16)->default('uploading'); // uploading|validating|approved|rejected|superseded
            $t->string('quarantine_path');              // incoming/<uid>/<id>
            $t->string('b2_key_id')->nullable();         // chave scoped da quarentena (revogada no fim)
            $t->json('validation_result')->nullable();
            $t->string('reject_reason')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('contrib_submissions'); }
};
