<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/** The order roles are listed in, most senior first. */
class RoleOrder
{
    /** @param array<int, int> $ids every role id, most senior first */
    public static function save(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $index => $id) {
                Role::whereKey($id)->update(['position' => $index + 1]);
            }
        });
    }

    /** Puts a new role just above the role everyone has, or last if there is no such role. */
    public static function add(Role $new): void
    {
        $ids = [];

        foreach (Role::whereKeyNot($new->id)->orderBy('position')->orderBy('id')->get() as $role) {
            if ($role->name === User::DEFAULT_ROLE) {
                $ids[] = $new->id;
            }

            $ids[] = $role->id;
        }

        self::save(array_values(array_unique([...$ids, $new->id])));
    }
}
