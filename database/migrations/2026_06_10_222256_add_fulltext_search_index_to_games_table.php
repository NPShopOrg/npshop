<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Index já criado diretamente no banco; este migration apenas registra formalmente.
        if (!$this->indexExists()) {
            Schema::table('games', function (Blueprint $table) {
                $table->fullText(['title', 'filename'], 'ft_search');
            });
        }
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropFullText('ft_search');
        });
    }

    private function indexExists(): bool
    {
        $result = \DB::select("SHOW INDEX FROM games WHERE Key_name = 'ft_search'");
        return !empty($result);
    }
};
