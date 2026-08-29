<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marca quando o usuário já foi avisado de que um título da wishlist
     * entrou na biblioteca — evita re-notificar o mesmo item.
     */
    public function up(): void
    {
        Schema::table('wishlists', function (Blueprint $table) {
            $table->timestamp('available_notified_at')->nullable()->after('titleid');
        });
    }

    public function down(): void
    {
        Schema::table('wishlists', function (Blueprint $table) {
            $table->dropColumn('available_notified_at');
        });
    }
};
