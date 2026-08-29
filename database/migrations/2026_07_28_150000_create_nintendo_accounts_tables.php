<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NPShop como AUTORIDADE de conta Nintendo (a "Nintendo não oficial").
 *
 * nintendo_accounts: UMA conta por NPShop-user (naid/nsa/dev_account gerados por nós).
 * Os 2 consoles do mesmo user compartilham a MESMA conta -> identidade + saves + OLSC
 * sincronizam POR CONTA (não por device). Ver kit_ban_safety_online / nso_olsc_cloud_save.
 *
 * nintendo_device_links: cada device do user ganha o SEU dev_account, apontando pra conta.
 * (Real Nintendo: device_account por device sob a mesma NA; aqui espelhamos.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nintendo_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('naid', 16)->unique();   // Nintendo Account ID (16-hex)
            $table->string('nsa', 16)->unique();     // Nintendo Service Account id (16-hex)
            // Material de chave p/ derivar a SEK do OLSC (deferido — opção 3 do RE). Quando
            // preenchido, o backend pode forjar o generate_key_seed_package cripto-válido.
            $table->json('key_material')->nullable();
            $table->timestamps();
        });

        Schema::create('nintendo_device_links', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 16)->unique();  // did Nintendo (16-hex, mesmo de console_states)
            $table->string('dev_account', 16)->unique(); // device_account id sob a conta
            $table->foreignId('nintendo_account_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nintendo_device_links');
        Schema::dropIfExists('nintendo_accounts');
    }
};
