<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_errors', function (Blueprint $table) {
            $table->unsignedSmallInteger('telemetry_version')->nullable()->after('context');
            $table->string('program_id', 32)->nullable()->after('sysmodule_version');
            $table->string('atmosphere_version', 64)->nullable()->after('cfw_version');
            $table->string('current_ip', 64)->nullable()->after('console_model');
            $table->string('network_type', 32)->nullable()->after('current_ip');
            $table->boolean('network_connected')->nullable()->after('network_type');
            $table->unsignedTinyInteger('wifi_percent')->nullable()->after('network_connected');
            $table->boolean('applet_mode')->nullable()->after('wifi_percent');
        });
    }

    public function down(): void
    {
        Schema::table('device_errors', function (Blueprint $table) {
            $table->dropColumn([
                'telemetry_version',
                'program_id',
                'atmosphere_version',
                'current_ip',
                'network_type',
                'network_connected',
                'wifi_percent',
                'applet_mode',
            ]);
        });
    }
};
