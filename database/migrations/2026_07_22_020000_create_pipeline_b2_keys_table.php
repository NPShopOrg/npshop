<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pipeline_b2_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->index();
            $t->string('b2_key_id')->unique();          // application key id (revogável)
            $t->text('b2_application_key');              // devolvido só na criação (guardar cifrado)
            $t->string('prefix')->default('games');      // escopo (namePrefix no B2)
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();     // set no revoke -> chave morta
            $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('pipeline_b2_keys'); }
};
