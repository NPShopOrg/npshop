<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('save_verification_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->uuid('save_id')->nullable()->index();
            $table->string('status', 40)->index();
            $table->json('provider_checked')->nullable();
            $table->string('found_provider', 20)->nullable();
            $table->string('found_file_id')->nullable();
            $table->text('found_path')->nullable();
            $table->text('expected_path')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('checked_at')->nullable()->index();
            $table->timestamp('dismissed_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['user_id', 'save_id'], 'save_verify_user_save_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('save_verification_items');
    }
};

