<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NPGuard — backups de NAND (BOOT0/BOOT1/rawnand) no B2.
 * Uma linha por COMPONENTE enviado; set_id agrupa os componentes de um mesmo backup.
 * Os bytes vão DIRETO console->B2 (presigned multipart); a VPS só coordena.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nand_backups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('device_id', 64)->index();
            $table->uuid('set_id')->index();                 // agrupa boot0+boot1+rawnand de um backup
            $table->string('serial', 32)->nullable()->index(); // serial do console (pasta do Hekate)
            $table->string('component', 16)->index();        // boot0 | boot1 | rawnand
            $table->string('storage_provider', 32)->default('b2');
            $table->string('bucket', 128)->nullable();
            $table->string('object_key', 1024);
            $table->string('upload_id', 512)->nullable();    // multipart em andamento; limpo ao completar
            $table->string('status', 16)->default('pending')->index(); // pending|completed|aborted
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('checksum_sha256', 64)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'set_id', 'component'], 'nand_backups_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nand_backups');
    }
};
