<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila humana dos relatos de reparo (POST /api/pipeline/report-repair).
 *
 * O relato vem de cliente NÃO-confiável: aqui é SUSPEITA, não fato. A linha
 * existe pra (1) deduplicar — vários contribuidores com o mesmo jogo relatam o
 * mesmo problema — e (2) dar rastro pro humano/validate-title decidir.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('repair_reports', function (Blueprint $table) {
            $table->id();
            $table->string('title_id', 16);
            $table->enum('content_type', ['base', 'update', 'dlc']);
            // Texto legível pra humano, uma linha por problema. NUNCA parseado.
            $table->text('problems')->nullable();
            // O que o B2 declarava na hora da detecção — pra comparar depois sem re-baixar.
            $table->json('hosted')->nullable();
            $table->string('detected_by', 60)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedInteger('reports_count')->default(1);
            $table->enum('status', ['open', 'confirmed', 'dismissed', 'repaired'])->default('open');
            $table->string('resolution', 255)->nullable();
            $table->timestamp('last_reported_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            // Dedup: no máximo um relato ABERTO por (title_id, content_type).
            $table->index(['title_id', 'content_type', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_reports');
    }
};
