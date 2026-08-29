<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hb_dlc_mod_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('base_title_id', 16);
            $table->string('dlc_program_id', 16);
            $table->unsignedBigInteger('hb_mod_pack_id');
            $table->boolean('is_required')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['base_title_id', 'dlc_program_id'], 'hb_dlc_mod_req_lookup_idx');
            $table->unique(['base_title_id', 'dlc_program_id', 'hb_mod_pack_id'], 'hb_dlc_mod_req_unique_idx');
            $table->foreign('hb_mod_pack_id', 'hb_dlc_mod_req_pack_fk')
                ->references('id')
                ->on('hb_mod_packs')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hb_dlc_mod_requirements');
    }
};
