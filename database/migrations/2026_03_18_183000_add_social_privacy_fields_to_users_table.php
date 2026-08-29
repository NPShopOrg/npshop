<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('social_profile_private')->default(false)->after('phone');
            $table->string('social_dm_privacy', 24)->default('everyone')->after('social_profile_private');
            $table->string('social_contact_privacy', 24)->default('followers')->after('social_dm_privacy');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'social_profile_private',
                'social_dm_privacy',
                'social_contact_privacy',
            ]);
        });
    }
};
