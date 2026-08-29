<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('push_subscriptions')) {
            Schema::create('push_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->text('endpoint');
                $table->char('endpoint_hash', 64);
                $table->string('public_key', 255)->nullable();
                $table->string('auth_token', 255)->nullable();
                $table->string('content_encoding', 32)->nullable();
                $table->string('user_agent', 512)->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'endpoint_hash'], 'push_subscriptions_user_hash_unique');
            });

            return;
        }

        Schema::table('push_subscriptions', function (Blueprint $table) {
            if (!Schema::hasColumn('push_subscriptions', 'endpoint_hash')) {
                $table->char('endpoint_hash', 64)->nullable()->after('endpoint');
            }
            if (!Schema::hasColumn('push_subscriptions', 'public_key')) {
                $table->string('public_key', 255)->nullable()->after('endpoint_hash');
            }
            if (!Schema::hasColumn('push_subscriptions', 'auth_token')) {
                $table->string('auth_token', 255)->nullable()->after('public_key');
            }
            if (!Schema::hasColumn('push_subscriptions', 'content_encoding')) {
                $table->string('content_encoding', 32)->nullable()->after('auth_token');
            }
            if (!Schema::hasColumn('push_subscriptions', 'user_agent')) {
                $table->string('user_agent', 512)->nullable()->after('content_encoding');
            }
            if (!Schema::hasColumn('push_subscriptions', 'last_seen_at')) {
                $table->timestamp('last_seen_at')->nullable()->after('user_agent');
            }
            if (!Schema::hasColumn('push_subscriptions', 'created_at')) {
                $table->timestamps();
            }
        });

        DB::table('push_subscriptions')
            ->select(['id', 'endpoint'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('push_subscriptions')
                        ->where('id', $row->id)
                        ->update(['endpoint_hash' => hash('sha256', (string) $row->endpoint)]);
                }
            });

        try {
            Schema::table('push_subscriptions', function (Blueprint $table) {
                $table->unique(['user_id', 'endpoint_hash'], 'push_subscriptions_user_hash_unique');
            });
        } catch (\Throwable) {
            // ignora se já existe ou se houver dados duplicados; o app segue funcional
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
