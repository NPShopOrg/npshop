<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metadados de catálogo indexados por infohash.
 *
 * Duas tabelas porque são dois datasets com coberturas diferentes:
 *
 * - `torrent_metadata_index`: infohash JÁ RESOLVIDO para title-ID, com nome,
 *   descrição e arte oficial da eShop. É o que permite identificar um .torrent
 *   sem depender do nome dos arquivos e sem consultar fonte externa (a nlib só
 *   conhece títulos oficiais, e tinfoil/B2 estão fora do ar).
 *
 * - `torrent_sources`: a lista de magnets com os dados do release (tamanho, ano,
 *   gênero, idiomas). É o inventário do que existe para importar; a resolução do
 *   magnet em .torrent continua precisando de swarm alcançável.
 *
 * Os dois são keyed por infohash para poderem ser cruzados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('torrent_metadata_index', function (Blueprint $table) {
            $table->id();
            $table->string('info_hash', 40)->unique();
            $table->string('title_id', 16)->index();
            $table->string('name', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('publisher', 255)->nullable();
            $table->text('intro')->nullable();
            $table->string('icon_url', 1000)->nullable();
            $table->string('banner_url', 1000)->nullable();
            $table->json('categories')->nullable();
            $table->json('screenshots')->nullable();
            // Como o title-ID foi deduzido na origem. Guardado porque nem toda
            // dedução tem a mesma confiança (nome de arquivo vs maior arquivo).
            $table->string('match_reason', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('torrent_sources', function (Blueprint $table) {
            $table->id();
            $table->string('info_hash', 40)->unique();
            $table->text('magnet');
            $table->string('title', 500)->nullable();
            $table->string('size_text', 64)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('topic_id', 32)->nullable();
            $table->string('topic_url', 500)->nullable();
            $table->string('year', 64)->nullable();
            $table->string('genre', 255)->nullable();
            $table->string('developer', 255)->nullable();
            $table->string('publisher', 255)->nullable();
            $table->string('interface_lang', 500)->nullable();
            $table->string('voice_lang', 500)->nullable();
            $table->string('package_format', 64)->nullable();
            // Marcado quando um .torrent desse infohash já entrou no catálogo:
            // é o que separa "falta importar" de "já está servido".
            $table->timestamp('imported_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('torrent_sources');
        Schema::dropIfExists('torrent_metadata_index');
    }
};
