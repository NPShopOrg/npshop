<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('usage_windows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('window_key', 16);
            $table->unsignedBigInteger('bytes_used')->default(0);
            $table->unsignedBigInteger('bytes_limit');
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->unique(['user_id', 'window_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_windows');
    }
};
