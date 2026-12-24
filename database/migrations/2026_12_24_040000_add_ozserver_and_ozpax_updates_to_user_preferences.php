<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discord announcements for OzServer and OzPAX, next to the ones for OzBays. On to begin with, as those are.
 * news_notifications is no longer used: news articles are part of the general announcements (news_general).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->integer('ozserver_updates')->default(1)->after('ozbays_updates');
            $table->integer('ozpax_updates')->default(1)->after('ozserver_updates');
        });
    }

    public function down(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->dropColumn(['ozserver_updates', 'ozpax_updates']);
        });
    }
};
