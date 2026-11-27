<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles and permissions, matching OzBays (same role ids, so imported role assignments line up).
 * Safe to re-run: it creates anything missing and re-syncs each role's permissions.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /** Role id => name. Lower id = more senior. */
    public const ROLES = [
        1 => 'Lead Developer',
        2 => 'Maintainer',
        3 => 'Contributor',
        4 => 'Developer',
        99 => 'Pilot',
    ];

    public const PERMISSIONS = [
        // System
        'edit settings',
        // Users
        'view users', 'view user data', 'edit user data', 'delete users',
        // OzBays airport & aircraft data
        'approve changes', 'update status', 'view data', 'import airports', 'delete airports',
        'review applications', 'view feedback', 'view assignment logs', 'view page access',
        // News & notifications
        'manage news', 'send notifications',
    ];

    public const ROLE_PERMISSIONS = [
        'Lead Developer' => self::PERMISSIONS,
        'Developer' => [
            'view users', 'import airports', 'view feedback', 'view assignment logs', 'view page access',
            'manage news', 'send notifications',
        ],
        'Maintainer' => ['approve changes', 'update status', 'view data', 'review applications'],
        'Contributor' => ['view data'],
        'Pilot' => [],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        foreach (self::ROLES as $id => $name) {
            $role = Role::where('name', $name)->first()
                ?? Role::create(['id' => $id, 'name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions(self::ROLE_PERMISSIONS[$name]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
