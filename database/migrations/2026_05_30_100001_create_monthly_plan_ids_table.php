<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_plan_ids', function (Blueprint $table) {
            $table->id();
            $table->string('plan_code', 64);
            $table->string('provider', 32);
            $table->string('currency', 8);
            $table->string('external_plan_id', 512);
            $table->timestamps();

            $table->unique(['plan_code', 'provider', 'currency'], 'monthly_plan_ids_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_plan_ids');
    }
};
