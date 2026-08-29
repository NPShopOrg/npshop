<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('device_codes', function (Blueprint $table) {
            if (!Schema::hasColumn('device_codes', 'console_name')) {
                $table->string('console_name', 80)->nullable()->after('serial');
            }
            if (!Schema::hasColumn('device_codes', 'switch_model')) {
                $table->string('switch_model', 24)->nullable()->after('console_name');
            }
            if (!Schema::hasColumn('device_codes', 'joycon_color')) {
                $table->string('joycon_color', 40)->nullable()->after('switch_model');
            }
            if (!Schema::hasColumn('device_codes', 'is_switch_lite')) {
                $table->boolean('is_switch_lite')->default(false)->after('joycon_color');
            }
            if (!Schema::hasColumn('device_codes', 'is_switch_oled')) {
                $table->boolean('is_switch_oled')->default(false)->after('is_switch_lite');
            }
        });
    }

    public function down(): void
    {
        Schema::table('device_codes', function (Blueprint $table) {
            $drop = [];
            foreach (['console_name', 'switch_model', 'joycon_color', 'is_switch_lite', 'is_switch_oled'] as $col) {
                if (Schema::hasColumn('device_codes', $col)) {
                    $drop[] = $col;
                }
            }
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};

