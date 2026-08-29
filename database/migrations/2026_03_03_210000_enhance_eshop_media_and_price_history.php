<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('eshop_titles')) {
            Schema::table('eshop_titles', function (Blueprint $table) {
                if (!Schema::hasColumn('eshop_titles', 'icon_url')) {
                    $table->text('icon_url')->nullable()->after('players');
                }

                if (!Schema::hasColumn('eshop_titles', 'hero_url')) {
                    $table->text('hero_url')->nullable()->after('icon_url');
                }
            });
        }

        if (!Schema::hasTable('eshop_price_histories')) {
            Schema::create('eshop_price_histories', function (Blueprint $table) {
                $table->id();
                $table->string('nsuid', 20);
                $table->string('region', 10)->nullable();
                $table->decimal('price_base', 10, 2)->nullable();
                $table->decimal('price_discount', 10, 2)->nullable();
                $table->string('currency', 5)->nullable();
                $table->timestamp('captured_at')->useCurrent();
                $table->timestamps();

                $table->index(['nsuid', 'captured_at'], 'eshop_price_histories_nsuid_captured_idx');
                $table->index(['nsuid', 'region', 'captured_at'], 'eshop_price_histories_region_idx');
            });
        }

        if (Schema::hasTable('eshop_titles') && Schema::hasTable('eshop_price_histories')) {
            $now = now();

            $rows = DB::table('eshop_titles')
                ->select(['nsuid', 'region', 'price_base', 'price_discount', 'currency', 'last_synced_at'])
                ->whereNotNull('price_base')
                ->orWhereNotNull('price_discount')
                ->get();

            foreach ($rows as $row) {
                DB::table('eshop_price_histories')->insert([
                    'nsuid' => (string) $row->nsuid,
                    'region' => trim((string) ($row->region ?? '')) ?: null,
                    'price_base' => $row->price_base,
                    'price_discount' => $row->price_discount,
                    'currency' => trim((string) ($row->currency ?? '')) ?: null,
                    'captured_at' => $row->last_synced_at ?? $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('eshop_price_histories')) {
            Schema::dropIfExists('eshop_price_histories');
        }

        if (Schema::hasTable('eshop_titles')) {
            Schema::table('eshop_titles', function (Blueprint $table) {
                if (Schema::hasColumn('eshop_titles', 'hero_url')) {
                    $table->dropColumn('hero_url');
                }

                if (Schema::hasColumn('eshop_titles', 'icon_url')) {
                    $table->dropColumn('icon_url');
                }
            });
        }
    }
};
