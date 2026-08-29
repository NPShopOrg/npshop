<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_follows', function (Blueprint $table) {
            $table->string('status', 16)->default('approved')->after('follower_id');
            $table->timestamp('approved_at')->nullable()->after('status');
        });

        DB::table('user_follows')
            ->whereNull('approved_at')
            ->update([
                'status' => 'approved',
                'approved_at' => now(),
            ]);
    }

    public function down(): void
    {
        Schema::table('user_follows', function (Blueprint $table) {
            $table->dropColumn([
                'status',
                'approved_at',
            ]);
        });
    }
};
