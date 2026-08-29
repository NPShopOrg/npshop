<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'save_sanitize_mode')) {
                $table->string('save_sanitize_mode', 20)
                    ->default('keep_all')
                    ->after('save_storage_provider');
            }

            if (!Schema::hasColumn('users', 'save_sanitize_keep_n')) {
                $table->unsignedSmallInteger('save_sanitize_keep_n')
                    ->nullable()
                    ->after('save_sanitize_mode');
            }
        });

        if (!Schema::hasTable('user_save_sanitize_overrides')) {
            Schema::create('user_save_sanitize_overrides', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('title_id', 32);
                $table->string('mode', 20)->default('keep_all');
                $table->unsignedSmallInteger('keep_n')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'title_id'], 'user_save_sanitize_unique');
                $table->index(['user_id', 'mode'], 'user_save_sanitize_mode_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_save_sanitize_overrides');

        Schema::table('users', function (Blueprint $table) {
            foreach (['save_sanitize_keep_n', 'save_sanitize_mode'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

