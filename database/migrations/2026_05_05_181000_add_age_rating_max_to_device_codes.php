<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_codes', function (Blueprint $table) {
            if (!Schema::hasColumn('device_codes', 'age_rating_max')) {
                $table->string('age_rating_max', 8)->nullable()->index()->after('switch_model');
            }
        });
    }

    public function down(): void
    {
        Schema::table('device_codes', function (Blueprint $table) {
            if (Schema::hasColumn('device_codes', 'age_rating_max')) {
                $table->dropColumn('age_rating_max');
            }
        });
    }
};
