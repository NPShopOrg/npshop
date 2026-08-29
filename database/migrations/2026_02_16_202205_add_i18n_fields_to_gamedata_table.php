<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gamedata', function (Blueprint $table) {
            $table->string('source_locale', 12)->nullable()->after('size');
            $table->json('name_i18n')->nullable()->after('source_locale');
            $table->json('description_i18n')->nullable()->after('name_i18n');
            $table->json('languages_json')->nullable()->after('description_i18n');
            $table->json('categories_json')->nullable()->after('languages_json');
            $table->json('screenshots_json')->nullable()->after('categories_json');
            $table->string('cover_url', 512)->nullable()->after('screenshots_json');
        });
    }

    public function down(): void
    {
        Schema::table('gamedata', function (Blueprint $table) {
            $table->dropColumn([
                'source_locale',
                'name_i18n',
                'description_i18n',
                'languages_json',
                'categories_json',
                'screenshots_json',
                'cover_url',
            ]);
        });
    }
};

