<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saves', function (Blueprint $table) {
            if (!Schema::hasColumn('saves', 'parsed_format')) {
                $table->string('parsed_format', 32)->nullable()->after('save_timestamp');
            }
            if (!Schema::hasColumn('saves', 'parsed_tools')) {
                $table->json('parsed_tools')->nullable()->after('parsed_format');
            }
            if (!Schema::hasColumn('saves', 'parsed_profiles')) {
                $table->json('parsed_profiles')->nullable()->after('parsed_tools');
            }
            if (!Schema::hasColumn('saves', 'parsed_stats')) {
                $table->json('parsed_stats')->nullable()->after('parsed_profiles');
            }
            if (!Schema::hasColumn('saves', 'progress_percent')) {
                $table->unsignedTinyInteger('progress_percent')->nullable()->after('parsed_stats');
            }
            if (!Schema::hasColumn('saves', 'progress_updated_at')) {
                $table->timestamp('progress_updated_at')->nullable()->after('progress_percent');
            }

            $table->index(['user_id', 'progress_percent']);
            $table->index(['user_id', 'title_id', 'progress_percent']);
        });
    }

    public function down(): void
    {
        Schema::table('saves', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'progress_percent']);
            $table->dropIndex(['user_id', 'title_id', 'progress_percent']);

            $table->dropColumn([
                'parsed_format',
                'parsed_tools',
                'parsed_profiles',
                'parsed_stats',
                'progress_percent',
                'progress_updated_at',
            ]);
        });
    }
};
