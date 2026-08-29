<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('site_settings')) {
            Schema::create('site_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        // Inserir chaves padrão para o Backblaze se não existirem
        $settings = [
            'b2_endpoint' => 's3.us-east-005.backblazeb2.com',
            'b2_region'   => 'us-east-005',
            'b2_bucket'   => 'npshop',
            'b2_key'      => '',
            'b2_secret'   => '',
        ];

        foreach ($settings as $key => $value) {
            DB::table('site_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down()
    {
        Schema::dropIfExists('site_settings');
    }
};
