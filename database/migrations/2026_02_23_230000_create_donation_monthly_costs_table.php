<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('donation_monthly_costs', function (Blueprint $table) {
            $table->id();
            $table->string('month_key', 7)->unique(); // YYYY-MM
            $table->decimal('storage', 12, 2)->default(0);
            $table->decimal('egress', 12, 2)->default(0);
            $table->decimal('vps', 12, 2)->default(0);
            $table->decimal('maintenance', 12, 2)->default(0);
            $table->decimal('support', 12, 2)->default(0);
            $table->decimal('base_goal', 12, 2)->default(0);
            $table->boolean('is_locked')->default(false);
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->index(['month_key', 'is_locked']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donation_monthly_costs');
    }
};
