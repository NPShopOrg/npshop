<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Código + QR de vínculo de PERFIL (estilo Nintendo, espelho do device_codes).
 *
 * O console (ou o app HB) inicia o vínculo de um perfil -> recebe user_code (XXXX-YYYY)
 * e QR. O user, logado no portal configurado, aprova -> o perfil é vinculado à conta NPShop.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_link_codes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('profile_id')->nullable()->constrained()->nullOnDelete();

            $table->string('device_id', 64)->nullable()->index(); // console de origem (16/32/40-hex)
            $table->string('account_uid', 32)->nullable();        // qual perfil no console
            $table->string('nickname', 64)->nullable();           // p/ exibir na aprovação

            $table->string('link_code', 64)->unique();  // segredo (análogo a device_code)
            $table->string('user_code', 12)->unique();  // humano: XXXX-YYYY

            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // preenchido na aprovação

            $table->enum('status', ['pending', 'approved', 'denied', 'expired'])->default('pending');
            $table->unsignedInteger('interval_sec')->default(5);
            $table->timestamp('expires_at');
            $table->timestamp('approved_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_link_codes');
    }
};
