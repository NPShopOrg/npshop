<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * nintendo_accounts passa de 1:1 -> 1:N com o user.
 *
 * Requisito: uma conta NPShop pode ter VÁRIAS contas Nintendo (uma por perfil).
 * Antes: user_id era UNIQUE. Agora: index simples + is_primary p/ marcar a conta
 * "canônica" do user (a que o contrato legado /api/hb/nintendo-account devolve).
 *
 * up() é idempotente: DDL no MySQL não é transacional, então cada passo é guardado
 * para sobreviver a re-execuções após falha parcial.
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = 'nintendo_accounts';

        // 1) Índice simples em user_id ANTES de cair o unique — o FK precisa de algum
        //    índice na coluna, então migra para este.
        if (!$this->hasIndex($table, 'nintendo_accounts_user_id_index')) {
            Schema::table($table, fn (Blueprint $t) => $t->index('user_id', 'nintendo_accounts_user_id_index'));
        }

        // 2) Derruba o UNIQUE(user_id) -> permite N contas por user.
        if ($this->hasIndex($table, 'nintendo_accounts_user_id_unique')) {
            Schema::table($table, fn (Blueprint $t) => $t->dropUnique('nintendo_accounts_user_id_unique'));
        }

        // 3) Colunas novas.
        Schema::table($table, function (Blueprint $t) use ($table) {
            if (!Schema::hasColumn($table, 'is_primary')) {
                $t->boolean('is_primary')->default(false)->after('user_id');
            }
            if (!Schema::hasColumn($table, 'label')) {
                $t->string('label', 64)->nullable()->after('is_primary');
            }
        });

        // 4) A(s) conta(s) já existentes viram primárias do respectivo user.
        DB::table($table)->where('is_primary', false)->update(['is_primary' => true]);
    }

    public function down(): void
    {
        $table = 'nintendo_accounts';

        // Garante no máx. 1 linha por user antes de restaurar o UNIQUE.
        $dupUserIds = DB::table($table)->select('user_id')->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')->pluck('user_id');
        foreach ($dupUserIds as $uid) {
            $keepId = DB::table($table)->where('user_id', $uid)
                ->orderByDesc('is_primary')->orderBy('id')->value('id');
            DB::table($table)->where('user_id', $uid)->where('id', '!=', $keepId)->delete();
        }

        if (Schema::hasColumn($table, 'is_primary') || Schema::hasColumn($table, 'label')) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $cols = array_values(array_filter(['is_primary', 'label'], fn ($c) => Schema::hasColumn($table, $c)));
                $t->dropColumn($cols);
            });
        }
        if (!$this->hasIndex($table, 'nintendo_accounts_user_id_unique')) {
            Schema::table($table, fn (Blueprint $t) => $t->unique('user_id'));
        }
        if ($this->hasIndex($table, 'nintendo_accounts_user_id_index')) {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex('nintendo_accounts_user_id_index'));
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        return count(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$index])) > 0;
    }
};
