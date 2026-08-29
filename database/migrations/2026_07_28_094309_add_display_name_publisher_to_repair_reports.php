<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * report-repair passou a mandar display_name + publisher (nome/editora reais
     * do Control NCA) para a fila de reparo mostrar o nome do jogo, não só o
     * titleid. Opcionais — nullable.
     */
    public function up(): void
    {
        Schema::table('repair_reports', function (Blueprint $table) {
            $table->string('display_name')->nullable()->after('content_type');
            $table->string('publisher')->nullable()->after('display_name');
        });
    }

    public function down(): void
    {
        Schema::table('repair_reports', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'publisher']);
        });
    }
};
