<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Discord role given to everyone who has signed in to a site (DiscordRoleSync). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('discord_role_id')->nullable()->unique()->after('members');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropUnique(['discord_role_id']);
            $table->dropColumn('discord_role_id');
        });
    }
};
