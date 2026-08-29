<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visibilidade de DESCOBERTA do perfil: quem pode te achar na busca de amigos.
 *
 * Eixo SEPARADO do social_profile_private, que continua respondendo outra pergunta:
 *   - social_discovery       -> se você APARECE na busca ('searchable' | 'code_only')
 *   - social_profile_private -> se seguir você exige APROVAÇÃO
 * Dá pra ser pesquisável e privado (aparece, mas precisa aceitar) ou invisível e
 * público (só entra por código, e quem entra já segue). Default 'searchable' mantém
 * o comportamento atual de quem já está na base.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('social_discovery', 24)->default('searchable')->after('social_profile_private');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('social_discovery');
        });
    }
};
