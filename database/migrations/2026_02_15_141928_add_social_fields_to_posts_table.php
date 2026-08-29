<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->boolean('is_announcement')->default(false)->after('is_public');
            $table->boolean('is_admin_broadcast')->default(false)->after('is_announcement');
            $table->string('media_url')->nullable()->after('body');
            $table->index(['is_public', 'is_admin_broadcast']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['is_public', 'is_admin_broadcast']);
            $table->dropColumn(['is_announcement', 'is_admin_broadcast', 'media_url']);
        });
    }
};
