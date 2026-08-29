<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

// Friend code (SW-XXXX-XXXX-XXXX) por conta Nintendo. Derivado da NSA (determinístico), armazenado
// + indexado pra o "adicionar amigo por código" resolver O(1). O emulador (NEXTENDO_API) e o site
// mostram esse código; o console trata IssueFriendCode como stub, então o formato é nosso.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nintendo_accounts', function (Blueprint $table) {
            $table->string('friend_code', 20)->nullable()->unique()->after('nsa');
        });

        // Backfill determinístico das contas existentes (mesma fórmula do model).
        foreach (DB::table('nintendo_accounts')->select('id', 'nsa')->get() as $row) {
            $code = self::deriveCode($row->nsa, 0);
            // resolve colisão bumpando o salt (astronômico, mas garantido)
            for ($salt = 1; DB::table('nintendo_accounts')->where('friend_code', $code)->where('id', '!=', $row->id)->exists(); $salt++) {
                $code = self::deriveCode($row->nsa, $salt);
            }
            DB::table('nintendo_accounts')->where('id', $row->id)->update(['friend_code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('nintendo_accounts', function (Blueprint $table) {
            $table->dropUnique(['friend_code']);
            $table->dropColumn('friend_code');
        });
    }

    private static function deriveCode(string $nsa, int $salt): string
    {
        // 15 hex = 60 bits <= PHP_INT_MAX (64-bit) -> hexdec é int exato, sem GMP.
        $h = hash('sha256', 'npshop-fc:' . strtolower($nsa) . ':' . $salt);
        $n = hexdec(substr($h, 0, 15)) % 1000000000000; // 12 dígitos
        $d = str_pad((string) $n, 12, '0', STR_PAD_LEFT);
        return 'SW-' . substr($d, 0, 4) . '-' . substr($d, 4, 4) . '-' . substr($d, 8, 4);
    }
};
