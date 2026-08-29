<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('eshop_titles')) {
            return;
        }

        Schema::table('eshop_titles', function (Blueprint $table) {
            if (!Schema::hasColumn('eshop_titles', 'slug')) {
                $table->string('slug')->nullable()->after('region');
                $table->index('slug');
            }

            if (!Schema::hasColumn('eshop_titles', 'product_url')) {
                $table->text('product_url')->nullable()->after('slug');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('eshop_titles')) {
            return;
        }

        Schema::table('eshop_titles', function (Blueprint $table) {
            if (Schema::hasColumn('eshop_titles', 'product_url')) {
                $table->dropColumn('product_url');
            }

            if (Schema::hasColumn('eshop_titles', 'slug')) {
                $table->dropIndex(['slug']);
                $table->dropColumn('slug');
            }
        });
    }
};
