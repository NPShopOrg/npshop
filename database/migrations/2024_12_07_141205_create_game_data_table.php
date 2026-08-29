<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateGameDataTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('gamedata', function (Blueprint $table) {
            $table->string('titleid', 16)->primary();
            $table->string('name', 256);
            $table->string('image', 512);
            $table->text('description')->nullable();
            $table->string('publisher', 64);
            $table->string('languages', 256);
            $table->tinyInteger('rating')->default(0);
            $table->string('size', 16);
            $table->timestamps(); // Para created_at e updated_at
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('gamedata');
    }
}
