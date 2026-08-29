<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('marketplace_offer_id')->nullable()->constrained('marketplace_offers')->nullOnDelete();
            $table->string('provider', 32)->index();
            $table->string('channel', 32)->default('affiliate')->index();
            $table->string('source_type', 32)->nullable()->index();
            $table->string('source_key', 64)->nullable()->index();
            $table->string('title')->nullable();
            $table->text('destination_url');
            $table->boolean('is_affiliate')->default(false)->index();
            $table->timestamp('clicked_at')->index();
            $table->timestamp('converted_at')->nullable()->index();
            $table->decimal('conversion_value', 10, 2)->nullable();
            $table->decimal('commission_amount', 10, 2)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_clicks');
    }
};
