<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PERFIL como entidade de 1ª classe.
 *
 * Um perfil = um usuário LOCAL do Switch (account_uid de 32-hex) = UMA conta Nintendo
 * (naid/nsa). Pendura DIRETO no user NPShop para permitir as duas travessias:
 *   - conta -> console -> perfil : Profile::where('device_id', <console>)
 *   - conta -> perfil -> console : $user->profiles com device_id atual
 *
 * O grafo de amigos (futuro) vive no nsa da conta Nintendo do perfil, então dois perfis
 * da mesma conta NPShop são identidades NSA distintas e PODEM ser amigos entre si.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();

            // Dono NPShop do perfil (1ª classe: pendura no user, não no console).
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // Identidade online do perfil (1 perfil = 1 conta Nintendo, cunhada na aprovação).
            $table->foreignId('nintendo_account_id')->nullable()
                ->constrained('nintendo_accounts')->nullOnDelete();

            // Console em que o perfil está ATIVO agora (perfil pode migrar de console).
            // 64 chars: o device_id do homebrew NPShop varia (16/32/40-hex), igual console_states.
            $table->string('device_id', 64)->nullable()->index();

            // uid local do perfil no Switch (128-bit = 32-hex maiúsculo). Único globalmente na prática.
            $table->string('account_uid', 32)->nullable()->unique();

            $table->string('nickname', 64)->nullable();
            $table->string('avatar_path')->nullable(); // ref em disco, NÃO o base64 da telemetria

            // detected  = visto na telemetria, ainda sem dono confirmado
            // pending   = código+QR emitido, aguardando aprovação
            // linked    = vinculado a um user NPShop + conta Nintendo cunhada
            // revoked   = desvinculado
            $table->enum('status', ['detected', 'pending', 'linked', 'revoked'])->default('detected');

            $table->timestamp('linked_at')->nullable();
            $table->timestamp('nsa_registered_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            $table->index(['device_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
