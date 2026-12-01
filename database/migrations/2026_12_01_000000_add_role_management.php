<?php

use App\Support\Attributes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Roles are managed on the website from here on, so this creates the starting roles and attributes (copied from
 * OzBays) once. Roles that already exist keep the attributes they have.
 */
return new class extends Migration
{
    /** name => [id, Discord role id, starting attributes] */
    private const ROLES = [
        'Lead Developer' => [1, '1454245065194213479', []], // always has every attribute
        'Maintainer' => [2, '1454245256764588172', ['approve changes', 'update status', 'view data', 'review applications']],
        'Contributor' => [3, '1454245362436149350', ['view data']],
        'Developer' => [4, '1528207402682417263', [
            'view users', 'import airports', 'view feedback', 'view assignment logs', 'view page access',
            'manage news', 'send notifications',
        ]],
        'Pilot' => [99, '1454245409169080512', []],
    ];

    private const ATTRIBUTES = [
        'OzSystems' => [
            'edit settings' => 'Change site settings',
            'view users' => 'See the user list',
            'view user data' => 'Open a user and see their details',
            'edit user data' => 'Give roles to users and take them away',
            'delete users' => 'Delete users',
            'manage roles' => 'Make roles and choose their attributes',
        ],
        'OzBays' => [
            'approve changes' => 'Approve airport and aircraft changes',
            'update status' => 'Enable and disable airports',
            'view data' => 'View airport and aircraft data',
            'import airports' => 'Import airports',
            'delete airports' => 'Delete airports',
            'review applications' => 'Review contributor applications',
            'view feedback' => 'Read feedback',
            'view assignment logs' => 'Read the bay assignment logs',
            'view page access' => 'See page access statistics',
            'manage news' => 'Write and edit news',
            'send notifications' => 'Send notifications to users',
        ],
    ];

    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('description')->nullable();
            $table->string('discord_role_id')->nullable()->unique();
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->string('group')->nullable();
            $table->string('description')->nullable();
        });

        $startingRoles = []; // attribute => newly made roles that start with it

        foreach (self::ROLES as $name => [$id, $discordRoleId, $attributes]) {
            $role = Role::where('name', $name)->first();

            if ($role === null) {
                $role = (new Role)->forceFill(['id' => $id, 'name' => $name, 'guard_name' => 'web']);

                foreach ($attributes as $attribute) {
                    $startingRoles[$attribute][] = $name;
                }
            }

            $role->forceFill(['discord_role_id' => $discordRoleId])->save();
        }

        foreach (self::ATTRIBUTES as $group => $attributes) {
            foreach ($attributes as $attribute => $description) {
                Attributes::add($attribute, $group, $description, $startingRoles[$attribute] ?? []);
            }
        }
    }

    public function down(): void
    {
        Attributes::remove('manage roles');

        Schema::table('permissions', fn (Blueprint $table) => $table->dropColumn(['group', 'description']));

        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['discord_role_id']);
            $table->dropColumn(['description', 'discord_role_id']);
        });
    }
};
