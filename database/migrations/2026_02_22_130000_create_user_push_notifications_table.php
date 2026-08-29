<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_push_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->string('type', 40)->default('news')->index();
            $table->string('title', 160);
            $table->text('message');
            $table->string('action_url', 1024)->nullable();
            $table->json('payload')->nullable();
            $table->boolean('is_read')->default(false)->index();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'is_read', 'created_at'], 'upn_user_read_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_push_notifications');
    }
};
