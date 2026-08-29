<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('site_settings')) {
            return;
        }

        $settings = [
            'hetzner_endpoint' => 'fsn1.your-objectstorage.com',
            'hetzner_region' => 'fsn1',
            'hetzner_bucket' => 'npshop',
            'hetzner_key' => '',
            'hetzner_secret' => '',
        ];

        $legacy = [
            'hetzner_endpoint' => 'b2_endpoint',
            'hetzner_region' => 'b2_region',
            'hetzner_bucket' => 'b2_bucket',
            'hetzner_key' => 'b2_key',
            'hetzner_secret' => 'b2_secret',
        ];

        foreach ($settings as $key => $default) {
            $existing = DB::table('site_settings')->where('key', $key)->value('value');
            if ($existing !== null) {
                continue;
            }

            $fallback = null;
            if (isset($legacy[$key])) {
                $fallback = DB::table('site_settings')->where('key', $legacy[$key])->value('value');
            }

            DB::table('site_settings')->updateOrInsert(
                ['key' => $key],
                [
                    'value' => $fallback !== null ? $fallback : $default,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down()
    {
        foreach (['hetzner_endpoint', 'hetzner_region', 'hetzner_bucket', 'hetzner_key', 'hetzner_secret'] as $key) {
            DB::table('site_settings')->where('key', $key)->delete();
        }
    }
};
