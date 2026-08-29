<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sysmodule_install_job_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('sysmodule_install_jobs')->cascadeOnDelete();
            $table->string('task_id', 96)->index();
            $table->string('device_id', 96)->index();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable()->index();
            $table->string('from_stage', 32)->nullable();
            $table->string('to_stage', 32)->nullable();
            $table->unsignedBigInteger('downloaded_bytes')->nullable();
            $table->unsignedTinyInteger('percent')->nullable();
            $table->unsignedSmallInteger('http_code')->nullable();
            $table->string('message', 512)->nullable();
            $table->string('correlation_id', 64)->nullable()->index();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['job_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sysmodule_install_job_events');
    }
};
