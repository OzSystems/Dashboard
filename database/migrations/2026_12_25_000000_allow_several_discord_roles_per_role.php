<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A role can give several Discord roles, and roles can share one (as OzBays' roles do OzBays Staff). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->json('discord_role_ids')->nullable());

        foreach (DB::table('roles')->whereNotNull('discord_role_id')->pluck('discord_role_id', 'id') as $id => $discordRoleId) {
            DB::table('roles')->where('id', $id)->update(['discord_role_ids' => json_encode([(string) $discordRoleId])]);
        }

        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['discord_role_id']);
            $table->dropColumn('discord_role_id');
        });
    }

    /** Keeps the first Discord role of each, where no other role has taken it. */
    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->string('discord_role_id')->nullable()->unique());

        $used = [];
        foreach (DB::table('roles')->whereNotNull('discord_role_ids')->orderBy('id')->pluck('discord_role_ids', 'id') as $id => $discordRoleIds) {
            $first = json_decode($discordRoleIds, true)[0] ?? null;

            if ($first !== null && ! in_array($first, $used, true)) {
                DB::table('roles')->where('id', $id)->update(['discord_role_id' => $first]);
                $used[] = $first;
            }
        }

        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('discord_role_ids'));
    }
};
