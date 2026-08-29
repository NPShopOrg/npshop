<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabelas de compatibilidade do emulador sobre o backend do NPShop.
 *
 * Tudo aqui e aditivo: nenhuma tabela existente muda de forma, e a unica coluna nova
 * (users.friend_code) e nullable. Amizade NAO ganha tabela propria de proposito — ela reusa
 * user_follows, que ja existe e ja tem pedido/aprovacao; "amigo" e o follow mutuo aprovado.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Friend code: derivado do id, mas GRAVADO. O emulador adiciona amigo POR codigo, e um
        // codigo so derivado obrigaria a varrer a tabela inteira a cada busca.
        if (!Schema::hasColumn('users', 'friend_code')) {
            Schema::table('users', function (Blueprint $t) {
                $t->string('friend_code', 20)->nullable()->unique()->after('email');
            });

            // Backfill. A derivacao esta duplicada aqui de proposito: um migration precisa rodar
            // igual daqui a um ano, mesmo que o controller tenha sido renomeado ou removido.
            DB::table('users')->select('id')->orderBy('id')->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('users')->where('id', $row->id)->update([
                        'friend_code' => self::deriveFriendCode((int) $row->id),
                    ]);
                }
            });
        }

        // Perfil do emulador: foto e Mii do Switch. Ficam separados de users.avatar_url porque
        // sao dados do console (JPEG do perfil + blob de Mii), nao o avatar do site.
        Schema::create('emu_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('name')->nullable();
            $t->longText('image')->nullable(); // JPEG em base64
            $t->text('mii')->nullable();
            $t->timestamps();
        });

        // Presenca: uma linha por conta, sobrescrita a cada batida. Nao e historico.
        Schema::create('emu_presences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('status')->default(0); // 0 = offline
            $t->string('app_id', 32)->nullable();          // title id em hex
            $t->text('app_field')->nullable();             // base64 opaco do jogo
            $t->string('app_detail')->nullable();          // "Single Player", ...
            $t->timestamp('seen_at')->nullable()->index();
            $t->timestamps();
        });

        // Historico de jogo, fundido no servidor para sobreviver a reinstalacao.
        Schema::create('emu_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title_id', 32);
            $t->string('name')->nullable();
            $t->longText('icon')->nullable();
            $t->unsignedBigInteger('seconds')->default(0);
            $t->string('last_played')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'title_id']);
        });

        // Estrela do amigo. Separado de user_follows porque e preferencia de quem olha,
        // nao um estado da relacao.
        Schema::create('emu_friend_favorites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('friend_id')->constrained('users')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'friend_id']);
        });

        // Favoritos da Mod Store (mods do GameBanana), para o coracao seguir a conta.
        Schema::create('emu_mod_favorites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('mod_id');
            $t->unsignedBigInteger('game_id')->nullable()->index();
            $t->string('name')->nullable();
            $t->string('author')->nullable();
            $t->string('category')->nullable();
            $t->text('thumbnail_url')->nullable();
            $t->text('profile_url')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'mod_id']);
        });

        // Relatorio de erro enviado pelo emulador.
        Schema::create('emu_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('error_code')->nullable();
            $t->text('comment')->nullable();
            $t->longText('log')->nullable();
            $t->timestamps();
        });

        // Denuncia de jogador.
        Schema::create('emu_player_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('target_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('reason')->nullable();
            $t->text('comment')->nullable();
            $t->timestamps();
        });
    }

    /** Mesma formula de DeviceCodeController::friendCodeFor, copiada para nao depender dele. */
    private static function deriveFriendCode(int $userId): string
    {
        $hash   = hash_hmac('sha256', (string) $userId, (string) config('app.key'));
        $digits = str_pad((string) (hexdec(substr($hash, 0, 12)) % 1000000000000), 12, '0', STR_PAD_LEFT);

        return sprintf('SW-%s-%s-%s', substr($digits, 0, 4), substr($digits, 4, 4), substr($digits, 8, 4));
    }

    public function down(): void
    {
        Schema::dropIfExists('emu_player_reports');
        Schema::dropIfExists('emu_reports');
        Schema::dropIfExists('emu_mod_favorites');
        Schema::dropIfExists('emu_friend_favorites');
        Schema::dropIfExists('emu_histories');
        Schema::dropIfExists('emu_presences');
        Schema::dropIfExists('emu_profiles');

        if (Schema::hasColumn('users', 'friend_code')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropUnique(['friend_code']);
                $t->dropColumn('friend_code');
            });
        }
    }
};
