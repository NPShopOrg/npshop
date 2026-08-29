<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('translations', function (Blueprint $table) {
            if (!Schema::hasColumn('translations', 'has_dubbing')) {
                $table->boolean('has_dubbing')->default(false)->after('archive_sha256')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('translations', function (Blueprint $table) {
            if (Schema::hasColumn('translations', 'has_dubbing')) {
                $table->dropColumn('has_dubbing');
            }
        });
    }
};
