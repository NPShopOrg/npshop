<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca quando a RENOVAÇÃO de uma assinatura recorrente foi cancelada pelo usuário.
 * NÃO afeta o acesso: premium é decidido por users.plan_expire_date, que fica intacto
 * (assinatura ativa até o vencimento, sem reembolso).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $t) {
            if (!Schema::hasColumn('donations', 'renewal_canceled_at')) {
                $t->timestamp('renewal_canceled_at')->nullable()->after('mp_preapproval_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $t) {
            if (Schema::hasColumn('donations', 'renewal_canceled_at')) {
                $t->dropColumn('renewal_canceled_at');
            }
        });
    }
};
