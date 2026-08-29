<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('device_codes', function (Blueprint $t) {
            $t->id();
            $t->string('device_code')->unique(); // armazenado como hash
            $t->string('user_code')->unique();   // mostrado pro usuário
            $t->string('device_id', 64)->nullable()->unique();
            $t->string('serial', 64)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('status', ['pending','approved','denied'])->default('pending');
            $t->unsignedInteger('interval_sec')->default(5);
            $t->timestamp('expires_at');
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();

            $t->index(['status', 'expires_at']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('device_codes');
    }
};
