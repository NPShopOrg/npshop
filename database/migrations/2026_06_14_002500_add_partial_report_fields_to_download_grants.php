<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('download_grants', function (Blueprint $table) {
            if (!Schema::hasColumn('download_grants', 'bytes_reported')) {
                $table->unsignedBigInteger('bytes_reported')->default(0)->after('bytes_accounted');
            }

            if (!Schema::hasColumn('download_grants', 'reported_at')) {
                $table->timestamp('reported_at')->nullable()->after('accounted_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('download_grants', function (Blueprint $table) {
            foreach (['reported_at', 'bytes_reported'] as $column) {
                if (Schema::hasColumn('download_grants', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
