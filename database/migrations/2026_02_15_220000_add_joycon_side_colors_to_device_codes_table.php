<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('device_codes', function (Blueprint $table) {
            if (!Schema::hasColumn('device_codes', 'joycon_left_color')) {
                $table->string('joycon_left_color', 40)->nullable()->after('joycon_color');
            }
            if (!Schema::hasColumn('device_codes', 'joycon_right_color')) {
                $table->string('joycon_right_color', 40)->nullable()->after('joycon_left_color');
            }
        });
    }

    public function down(): void
    {
        Schema::table('device_codes', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('device_codes', 'joycon_left_color')) {
                $drop[] = 'joycon_left_color';
            }
            if (Schema::hasColumn('device_codes', 'joycon_right_color')) {
                $drop[] = 'joycon_right_color';
            }
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};

