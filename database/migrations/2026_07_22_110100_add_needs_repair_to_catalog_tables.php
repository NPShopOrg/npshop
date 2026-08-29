<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca de "conteúdo publicado precisa de reparo" nas 3 tabelas do catálogo.
 *
 * NÃO desativa nada: derrubar conteúdo do ar por relato de cliente é vetor de
 * abuso óbvio. A marca só (1) entra na fila humana e (2) NEUTRALIZA a regra de
 * aceitação — conteúdo marcado deixa de ser "já validado/publicado", então o
 * próximo contribuidor que tiver o jogo republica por cima e conserta sozinho,
 * sem endpoint novo e sem gastar CPU da VPS.
 */
return new class extends Migration {
    private const TABLES = ['games', 'game_updates', 'game_dlcs'];

    public function up(): void
    {
        foreach (self::TABLES as $t) {
            if (!Schema::hasTable($t) || Schema::hasColumn($t, 'needs_repair_at')) {
                continue;
            }
            Schema::table($t, function (Blueprint $table) {
                $table->timestamp('needs_repair_at')->nullable();
                $table->string('repair_reason', 500)->nullable();
                $table->index('needs_repair_at');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $t) {
            if (!Schema::hasTable($t) || !Schema::hasColumn($t, 'needs_repair_at')) {
                continue;
            }
            Schema::table($t, function (Blueprint $table) {
                $table->dropIndex(['needs_repair_at']);
                $table->dropColumn(['needs_repair_at', 'repair_reason']);
            });
        }
    }
};
