<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('saves', function (Blueprint $table) {
            if (!Schema::hasColumn('saves', 'gdrive_file_id')) {
                $table->string('gdrive_file_id')->nullable()->after('path');
            }
            if (!Schema::hasColumn('saves', 'gdrive_path')) {
                $table->text('gdrive_path')->nullable()->after('gdrive_file_id');
            }
            if (!Schema::hasColumn('saves', 'content_type')) {
                $table->string('content_type')->nullable()->after('gdrive_path');
            }
            
            // Campos de metadados do Switch (.save_meta)
            if (!Schema::hasColumn('saves', 'save_data_size')) {
                $table->unsignedBigInteger('save_data_size')->default(0)->after('content_type');
            }
            if (!Schema::hasColumn('saves', 'journal_size')) {
                $table->unsignedBigInteger('journal_size')->default(0)->after('save_data_size');
            }
            if (!Schema::hasColumn('saves', 'save_data_type')) {
                $table->unsignedTinyInteger('save_data_type')->default(0)->after('journal_size');
            }
            if (!Schema::hasColumn('saves', 'save_data_rank')) {
                $table->unsignedTinyInteger('save_data_rank')->default(0)->after('save_data_type');
            }
            if (!Schema::hasColumn('saves', 'save_data_index')) {
                $table->unsignedSmallInteger('save_data_index')->default(0)->after('save_data_rank');
            }
            if (!Schema::hasColumn('saves', 'owner_id')) {
                $table->unsignedBigInteger('owner_id')->default(0)->after('save_data_index');
            }
            if (!Schema::hasColumn('saves', 'save_space_id')) {
                $table->unsignedInteger('save_space_id')->default(0)->after('owner_id');
            }
            if (!Schema::hasColumn('saves', 'save_revision')) {
                $table->unsignedInteger('save_revision')->default(0)->after('save_space_id');
            }
            if (!Schema::hasColumn('saves', 'save_timestamp')) {
                $table->timestamp('save_timestamp')->nullable()->after('save_revision');
            }
        });
    }

    public function down(): void
    {
        Schema::table('saves', function (Blueprint $table) {
            $table->dropColumn([
                'gdrive_file_id', 'gdrive_path', 'content_type',
                'save_data_size', 'journal_size', 'save_data_type', 'save_data_rank', 'save_data_index',
                'owner_id', 'save_space_id', 'save_revision', 'save_timestamp'
            ]);
        });
    }
};
