<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saves', function (Blueprint $table) {
            // Adiciona device_id para rastreabilidade
            $table->string('device_id', 64)->nullable()->after('user_id');
            
            // Índice para queries rápidas por device
            $table->index(['device_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('saves', function (Blueprint $table) {
            $table->dropIndex(['device_id', 'user_id']);
            $table->dropColumn('device_id');
        });
    }
};
