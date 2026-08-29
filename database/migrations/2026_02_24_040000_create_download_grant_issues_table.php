<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('download_grant_issues', function (Blueprint $table) {
            $table->id();
            $table->string('grant_uuid', 36);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('file_id', 1024);
            $table->string('cdn_path', 1024)->nullable();
            $table->char('url_sha256', 64);
            $table->string('device_id', 64)->nullable();
            $table->string('client_ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index('grant_uuid');
            $table->index('user_id');
            $table->index('issued_at');
            $table->index('cdn_path');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('download_grant_issues');
    }
};
