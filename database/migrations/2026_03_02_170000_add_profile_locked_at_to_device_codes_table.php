<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $afterColumn = Schema::hasColumn('device_codes', 'revoked_at') ? 'revoked_at' : 'updated_at';

        Schema::table('device_codes', function (Blueprint $table) use ($afterColumn) {
            if (!Schema::hasColumn('device_codes', 'profile_locked_at')) {
                $table->timestamp('profile_locked_at')->nullable()->after($afterColumn);
            }
        });
    }

    public function down(): void
    {
        Schema::table('device_codes', function (Blueprint $table) {
            if (Schema::hasColumn('device_codes', 'profile_locked_at')) {
                $table->dropColumn('profile_locked_at');
            }
        });
    }
};
