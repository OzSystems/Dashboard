<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds and removes attributes (permissions). Attributes are only ever made in migrations, because code has to
 * check for them; which roles have them is then managed on the website.
 */
class Attributes
{
    /** @param array<int, string> $roles names of existing roles to give the attribute to straight away */
    public static function add(string $name, string $group, string $description, array $roles = []): void
    {
        $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        $permission->forceFill(['group' => $group, 'description' => $description]);

        // The column is newer than the first attributes
        if (Schema::hasColumn('permissions', 'site')) {
            $permission->site = Str::lower($group);
        }

        $permission->save();

        Role::whereIn('name', ['Lead Developer', ...$roles])->get()->each->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public static function remove(string $name): void
    {
        Permission::where('name', $name)->get()->each->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
