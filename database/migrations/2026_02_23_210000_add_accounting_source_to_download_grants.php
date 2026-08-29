<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('download_grants', function (Blueprint $table) {
            if (!Schema::hasColumn('download_grants', 'accounting_source')) {
                $table->string('accounting_source', 32)->default('none')->after('bytes_accounted');
            }
            if (!Schema::hasColumn('download_grants', 'accounted_at')) {
                $table->timestamp('accounted_at')->nullable()->after('accounting_source');
            }
        });
    }

    public function down(): void
    {
        Schema::table('download_grants', function (Blueprint $table) {
            foreach (['accounting_source', 'accounted_at'] as $column) {
                if (Schema::hasColumn('download_grants', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

