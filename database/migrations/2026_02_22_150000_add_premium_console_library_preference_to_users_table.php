<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'show_premium_library_on_console')) {
                // null = fallback dinâmico (true para premium, false para não premium)
                $table->boolean('show_premium_library_on_console')
                    ->nullable()
                    ->after('notify_push_news');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'show_premium_library_on_console')) {
                $table->dropColumn('show_premium_library_on_console');
            }
        });
    }
};

