<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('base_titleid', 16)->nullable()->index();
            $table->string('build_id', 32)->nullable()->index();
            $table->unsignedBigInteger('header_size')->nullable();
            $table->boolean('is_truncated')->default(false)->index();
            $table->boolean('is_valid_pfs0')->default(false)->index();
        });
    }

    public function down(): void
    {
    }
};
