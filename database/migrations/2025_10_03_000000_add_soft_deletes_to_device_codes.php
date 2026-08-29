<?php
// database/migrations/2025_10_03_000000_add_soft_deletes_to_device_codes.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('device_codes', function (Blueprint $table) {
            if (!Schema::hasColumn('device_codes', 'deleted_at')) {
                $table->softDeletes()->index();
            }
        });
    }
    public function down(): void {
        Schema::table('device_codes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
