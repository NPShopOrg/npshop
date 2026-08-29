<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('tinfoil_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // pertence a App\Models\User
            $table->string('username', 8)->unique(); // alfanumérico curto
            $table->string('password', 60); // bcrypt hash
            $table->boolean('active')->default(true);
            $table->string('label')->nullable(); // opcional: descrição curta
            $table->timestamps();

            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('tinfoil_users');
    }
};
