<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('hb_app_releases', function (Blueprint $table) {
            $table->unsignedBigInteger('required_github_user_id')->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('hb_app_releases', function (Blueprint $table) {
            $table->dropColumn('required_github_user_id');
        });
    }
};
