<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateGamesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('url', 128);
            $table->string('filename', 256)->nullable();
            $table->string('title', 256)->nullable();
            $table->string('titleid', 16)->nullable();
            $table->string('type', 16)->nullable();
            $table->string('version', 16)->nullable();
            $table->string('fileSize', 128)->default('0')->nullable();
            $table->string('md5Checksum', 64)->nullable();
            $table->string('folder', 32)->nullable();
            $table->string('root', 64)->nullable();
            $table->string('owner', 64)->nullable();
            $table->boolean('shared')->default(1)->nullable();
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
        Schema::dropIfExists('games');
    }
}
