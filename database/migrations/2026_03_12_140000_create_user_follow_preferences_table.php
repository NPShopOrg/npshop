<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_follow_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('followed_user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('notify_new_posts')->default(true);
            $table->timestamps();

            $table->unique(['follower_id', 'followed_user_id'], 'ufp_unique_pair');
            $table->index(['followed_user_id', 'notify_new_posts']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_follow_preferences');
    }
};
