<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bunny_forwarded_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->timestamp('received_at')->index();
            $table->char('grant_uuid', 36)->nullable()->index();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedBigInteger('bytes_sent')->default(0);
            $table->string('file_path', 1024)->nullable();
            $table->string('batch_key', 1100)->nullable();
            $table->boolean('was_parsed')->default(false)->index();
            $table->boolean('was_accounted')->default(false)->index();
            $table->unsignedBigInteger('applied_bytes')->default(0);
            $table->text('url')->nullable();
            $table->text('raw_line')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bunny_forwarded_logs');
    }
};

