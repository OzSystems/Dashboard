<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A role, with the Discord roles its members are given. Roles can share a Discord role: someone keeps it for as long
 * as any of their roles gives it.
 *
 * @property array<int, string>|null $discord_role_ids
 * @property array<int, string>|null $divisions where its members can use attributes that are limited by division
 */
class Role extends SpatieRole
{
    protected $casts = ['discord_role_ids' => 'array', 'divisions' => 'array'];

    /** @return array<int, string> every Discord role that a role here gives */
    public static function allDiscordRoleIds(): array
    {
        return static::whereNotNull('discord_role_ids')->pluck('discord_role_ids')
            ->flatten()->map(fn ($id) => (string) $id)->unique()->values()->all();
    }
}
