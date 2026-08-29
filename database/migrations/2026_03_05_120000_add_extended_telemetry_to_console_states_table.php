<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('console_states')) {
            return;
        }

        Schema::table('console_states', function (Blueprint $table) {
            if (!Schema::hasColumn('console_states', 'installed_saves')) {
                $table->json('installed_saves')->nullable()->after('installed_games');
            }
            if (!Schema::hasColumn('console_states', 'accounts')) {
                $table->json('accounts')->nullable()->after('installed_saves');
            }
            if (!Schema::hasColumn('console_states', 'storage_stats')) {
                $table->json('storage_stats')->nullable()->after('accounts');
            }
            if (!Schema::hasColumn('console_states', 'software_versions')) {
                $table->json('software_versions')->nullable()->after('storage_stats');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('console_states')) {
            return;
        }

        Schema::table('console_states', function (Blueprint $table) {
            $drop = [];
            foreach (['installed_saves', 'accounts', 'storage_stats', 'software_versions'] as $col) {
                if (Schema::hasColumn('console_states', $col)) {
                    $drop[] = $col;
                }
            }
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};

