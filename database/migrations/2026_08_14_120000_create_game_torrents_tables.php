<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Repositório de torrents do catálogo.
 *
 * Duas tabelas porque um torrent é um CONTÊINER: um único .torrent costuma trazer
 * base + updates + DLCs (às vezes de títulos diferentes). O NRO faz stream-install
 * de UM arquivo por vez, então ele precisa do mapa arquivo→título com o índice do
 * arquivo dentro do torrent (file_index) para pedir as peças daquele arquivo em
 * ordem sequencial.
 *
 *   game_torrents       -> o torrent (infohash, magnet, .torrent, trackers)
 *   game_torrent_files  -> cada arquivo relevante dentro dele, ligado a um título
 *
 * Arquivos irrelevantes do torrent (readme, capas, roms de outro console) não viram
 * linha aqui — o catálogo só publica o que sabe instalar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_torrents', function (Blueprint $table) {
            $table->id();

            // Identidade BitTorrent. info_hash em hex minúsculo: 40 chars (v1/SHA-1)
            // ou 64 (v2/SHA-256). Único: o mesmo torrent não entra duas vezes.
            $table->string('info_hash', 64)->unique();
            $table->string('name', 512);

            // Fontes. Guardamos as DUAS: magnet resolve sem hospedar nada, o .torrent
            // dispensa DHT/metadata-fetch e faz o console começar a baixar na hora.
            $table->text('magnet')->nullable();
            $table->string('torrent_path', 512)->nullable();   // caminho no disco `torrent_disk`
            $table->string('torrent_disk', 32)->default('local');
            $table->json('trackers')->nullable();

            $table->unsignedBigInteger('total_bytes')->default(0);
            $table->unsignedInteger('file_count')->default(0);
            $table->unsignedBigInteger('piece_length')->nullable();

            // Publicação: só torrent ativo aparece no catálogo do console.
            $table->boolean('is_active')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['is_active', 'published_at']);
        });

        Schema::create('game_torrent_files', function (Blueprint $table) {
            $table->id();

            $table->foreignId('game_torrent_id')->constrained('game_torrents')->cascadeOnDelete();

            // Índice do arquivo DENTRO do torrent — é o que o cliente usa para priorizar
            // as peças desse arquivo (download sequencial) e ignorar o resto.
            $table->unsignedInteger('file_index');
            $table->string('path', 1024);                 // caminho relativo dentro do torrent
            $table->unsignedBigInteger('size_bytes')->default(0);

            // Vínculo com o catálogo. game_id é opcional: dá para cadastrar o torrent
            // antes da Game row existir (mesma ideia da wishlist por titleid).
            $table->foreignId('game_id')->nullable()->constrained('games')->nullOnDelete();
            $table->string('title_id', 16)->nullable();        // tid do CONTEÚDO (update/DLC têm o seu)
            $table->string('base_title_id', 16)->nullable();   // tid do jogo BASE, para agrupar

            $table->enum('kind', ['base', 'update', 'dlc'])->default('base');
            $table->string('version', 32)->nullable();          // só para update
            $table->string('package_format', 8)->nullable();    // nsp | nsz | xci | xcz

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(['game_torrent_id', 'file_index']);
            $table->index(['title_id', 'kind', 'is_active']);
            $table->index(['base_title_id', 'kind', 'is_active']);
            $table->index('game_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_torrent_files');
        Schema::dropIfExists('game_torrents');
    }
};
