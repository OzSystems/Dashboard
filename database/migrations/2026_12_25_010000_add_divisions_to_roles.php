<?php

use App\Models\User;
use App\Support\Attributes;
use App\Support\RoleOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Roles have divisions, which limit where their members can use some attributes (config ozsystems.division_attributes).
 * OzBays' Maintainer and Contributor become the PAC ones, keeping their members, and there is one of each for the USA.
 * OzBays no longer looks at role names, so what it did by name is two new attributes.
 */
return new class extends Migration
{
    private const DEVELOPER = 'listed as developer';

    private const DATA_TEAM = 'listed as data team';

    /** Old name => [name for PAC, name for the USA] */
    private const ROLES = [
        'Maintainer' => ['OzBays: PAC Maintainer', 'OzBays: US Maintainer'],
        'Contributor' => ['OzBays: PAC Contributor', 'OzBays: US Contributor'],
    ];

    public function up(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->json('divisions')->nullable());

        foreach (self::ROLES as $old => [$pac]) {
            if (! Role::where('name', $pac)->exists()) {
                Role::where('name', $old)->update(['name' => $pac]);
            }
        }

        Attributes::add(self::DEVELOPER, 'OzBays', "Shown under Development Team on OzBays' team page", ['Developer']);
        Attributes::add(self::DATA_TEAM, 'OzBays', "Shown under Data Maintaining Team on OzBays' team page", array_column(self::ROLES, 0));

        // OzBays' airport pages now need this, where any of its admin attributes used to do
        if ($viewData = Permission::where('name', 'view data')->first()) {
            Role::where('name', 'Developer')->first()?->givePermissionTo($viewData);
        }

        foreach (self::ROLES as [$pac, $us]) {
            $like = Role::where('name', $pac)->first();
            $role = Role::firstOrCreate(['name' => $us, 'guard_name' => 'web']);

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($like?->permissions ?? []);
                $this->placeAfter($role, $like);
            }
        }

        $this->setDivisions([User::LEAD_ROLE, 'Developer'], ['PAC', 'USA']);
        $this->setDivisions(array_column(self::ROLES, 0), ['PAC']);
        $this->setDivisions(array_column(self::ROLES, 1), ['USA']);
    }

    /** Members of the US roles lose them. */
    public function down(): void
    {
        Role::whereIn('name', array_column(self::ROLES, 1))->get()->each->delete();

        foreach (self::ROLES as $old => [$pac]) {
            Role::where('name', $pac)->update(['name' => $old]);
        }

        Attributes::remove(self::DEVELOPER);
        Attributes::remove(self::DATA_TEAM);

        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('divisions'));
    }

    private function setDivisions(array $roles, array $divisions): void
    {
        DB::table('roles')->whereIn('name', $roles)->update(['divisions' => json_encode($divisions)]);
    }

    private function placeAfter(Role $role, ?Role $like): void
    {
        RoleOrder::add($role);

        if ($like !== null) {
            $ids = Role::whereKeyNot($role->id)->orderBy('position')->orderBy('id')->pluck('id')->all();
            array_splice($ids, array_search($like->id, $ids) + 1, 0, [$role->id]);
            RoleOrder::save($ids);
        }
    }
};
