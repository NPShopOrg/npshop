<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('titledb_entries', function (Blueprint $table) {
            $table->text('banner_url')->nullable();
            $table->text('icon_url')->nullable();
            $table->longText('description')->nullable();
            $table->string('developer')->nullable();
            $table->string('publisher')->nullable();
            $table->json('categories')->nullable();
            $table->string('release_date')->nullable();
            $table->integer('rating')->nullable();
            $table->integer('number_of_players')->nullable();
        });
    }

    public function down()
    {
        Schema::table('titledb_entries', function (Blueprint $table) {
            $table->dropColumn([
                'banner_url',
                'icon_url',
                'description',
                'developer',
                'publisher',
                'categories',
                'release_date',
                'rating',
                'number_of_players'
            ]);
        });
    }
};
