<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sysmodule_install_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('task_id', 96)->unique();
            $table->string('device_id', 96)->index();
            $table->string('game_id', 64)->nullable()->index();
            $table->string('action', 32)->default('install_stream')->index();
            $table->string('status', 32)->default('queued')->index();
            $table->string('stage', 32)->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->text('download_url')->nullable();
            $table->text('resolved_url')->nullable();
            $table->string('content_name', 255)->nullable();
            $table->string('storage', 16)->default('sd');
            $table->unsignedBigInteger('expected_size')->default(0);
            $table->unsignedBigInteger('downloaded_bytes')->default(0);
            $table->unsignedTinyInteger('percent')->default(0);
            $table->unsignedSmallInteger('http_code')->nullable();
            $table->string('authorization_token', 255)->nullable();
            $table->string('message', 512)->nullable();
            $table->unsignedInteger('retries')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['device_id', 'version']);
            $table->index(['device_id', 'status', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sysmodule_install_jobs');
    }
};
