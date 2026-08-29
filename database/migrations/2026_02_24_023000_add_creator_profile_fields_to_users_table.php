<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('creator_bio')->nullable()->after('title');
            $table->string('creator_channel_name', 120)->nullable()->after('creator_bio');
            $table->string('creator_channel_url', 255)->nullable()->after('creator_channel_name');
            $table->string('creator_contact_email', 180)->nullable()->after('creator_channel_url');
            $table->string('creator_media_kit_url', 255)->nullable()->after('creator_contact_email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'creator_bio',
                'creator_channel_name',
                'creator_channel_url',
                'creator_contact_email',
                'creator_media_kit_url',
            ]);
        });
    }
};
