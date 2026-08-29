<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('reposted_post_id')
                ->nullable()
                ->after('user_id')
                ->constrained('posts')
                ->nullOnDelete();
            $table->unsignedInteger('share_count')->default(0)->after('comment_count');
            $table->index(['reposted_post_id', 'created_at'], 'posts_reposted_post_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex('posts_reposted_post_created_idx');
            $table->dropConstrainedForeignId('reposted_post_id');
            $table->dropColumn('share_count');
        });
    }
};
