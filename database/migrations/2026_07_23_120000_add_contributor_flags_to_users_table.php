<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Colunas de contribuidor (/api/contrib). O ContribController já LIA
 * is_contributor/contrib_banned/contrib_quota_bytes, mas elas nunca existiram:
 * o flag caía sempre em null, então só admin conseguia contribuir.
 *
 * Backfill: quem já tem role admin.* vira contribuidor — administrar o catálogo
 * (ou a infra) implica contribuir com ele.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'is_contributor')) {
                $table->boolean('is_contributor')->default(false)->after('is_beta');
            }
            if (!Schema::hasColumn('users', 'contrib_banned')) {
                $table->boolean('contrib_banned')->default(false)->after('is_contributor');
            }
            if (!Schema::hasColumn('users', 'contrib_quota_bytes')) {
                $table->unsignedBigInteger('contrib_quota_bytes')->nullable()->after('contrib_banned');
            }
        });

        DB::table('users')->whereIn('id', function ($q) {
            $q->select('model_id')->from('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', \App\Models\User::class)
                ->where('roles.name', 'like', 'admin.%');
        })->update(['is_contributor' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['contrib_quota_bytes', 'contrib_banned', 'is_contributor'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
