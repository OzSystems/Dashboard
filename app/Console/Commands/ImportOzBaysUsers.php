<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\RoleOrder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Copies accounts from the OzBays database into OzSystems: users, their preferences, roles, permissions and
 * role assignments. Safe to re-run - existing rows are updated in place (matched by CID, and roles/permissions
 * by name), and nothing in OzBays is changed. Meant for the cutover: a later re-run overwrites profile changes
 * made in OzSystems since, and gives back OzBays roles that were removed here.
 */
#[Signature('ozsystems:import-ozbays
    {--connection=ozbays : Database connection to read OzBays from}
    {--dry-run : Show what would be imported without writing anything}')]
#[Description('Import users, preferences, roles and permissions from the OzBays database')]
class ImportOzBaysUsers extends Command
{
    /** OzBays' roles that have another name here. */
    private const RENAMED_ROLES = [
        'Pilot' => User::DEFAULT_ROLE,
        'Maintainer' => 'OzBays: PAC Maintainer',
        'Contributor' => 'OzBays: PAC Contributor',
    ];

    private const USER_MODEL = 'App\\Models\\User';

    public function handle(): int
    {
        $source = DB::connection($this->option('connection'));

        try {
            $source->getPdo();
        } catch (Throwable $e) {
            $this->error("Cannot connect to the OzBays database ({$this->option('connection')}): {$e->getMessage()}");

            return self::FAILURE;
        }

        $users = $this->rows($source, 'users', 'users');
        $preferences = $this->rows($source, 'user_preferences', 'user_preferences')
            ->whereIn('user_id', $users->pluck('id'));
        $roles = $source->table('roles')->get();
        $permissions = $source->table('permissions')->get();
        $rolePermissions = $source->table('role_has_permissions')->get();
        $userRoles = $source->table('model_has_roles')->where('model_type', self::USER_MODEL)->get();
        $userPermissions = $source->table('model_has_permissions')->where('model_type', self::USER_MODEL)->get();

        $this->table(['What', 'Rows in OzBays'], [
            ['Users', $users->count()],
            ['User preferences', $preferences->count()],
            ['Roles', $roles->count()],
            ['Permissions', $permissions->count()],
            ['Role permissions', $rolePermissions->count()],
            ['User roles', $userRoles->count()],
            ['User permissions', $userPermissions->count()],
        ]);

        if ($this->option('dry-run')) {
            $this->info('Dry run - nothing was written.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($users, $preferences, $roles, $permissions, $rolePermissions, $userRoles, $userPermissions) {
            // Roles and permissions are matched by name, as ids can differ between the two databases. OzBays'
            // Pilot is VATSIM Member here, for one.
            $newRoleIds = [];
            $roleIds = $roles->mapWithKeys(function ($role) use (&$newRoleIds) {
                $name = self::RENAMED_ROLES[$role->name] ?? $role->name;
                $local = Role::firstOrCreate(['name' => $name, 'guard_name' => $role->guard_name]);

                if ($local->wasRecentlyCreated) {
                    $newRoleIds[$role->id] = true;
                    RoleOrder::add($local);
                }

                return [$role->id => $local->id];
            });
            $permissionIds = $permissions->mapWithKeys(fn ($permission) => [
                $permission->id => Permission::firstOrCreate(['name' => $permission->name, 'guard_name' => $permission->guard_name])->id,
            ]);

            foreach ($users->chunk(500) as $chunk) {
                DB::table('users')->upsert($chunk->all(), ['id']);
            }

            foreach ($preferences->chunk(500) as $chunk) {
                $rows = $chunk->map(fn ($row) => collect($row)->except('id')->all())->all();
                DB::table('user_preferences')->upsert($rows, ['user_id']);
            }

            // Roles OzSystems already has keep their own attributes, as those are managed on the website
            DB::table('role_has_permissions')->insertOrIgnore($rolePermissions
                ->filter(fn ($row) => isset($newRoleIds[$row->role_id], $permissionIds[$row->permission_id]))
                ->map(fn ($row) => ['role_id' => $roleIds[$row->role_id], 'permission_id' => $permissionIds[$row->permission_id]])
                ->all());

            $userIds = $users->pluck('id')->flip();

            foreach ($userRoles->filter(fn ($row) => isset($roleIds[$row->role_id], $userIds[$row->model_id]))->chunk(500) as $chunk) {
                DB::table('model_has_roles')->insertOrIgnore($chunk->map(fn ($row) => [
                    'role_id' => $roleIds[$row->role_id],
                    'model_type' => self::USER_MODEL,
                    'model_id' => $row->model_id,
                ])->all());
            }

            foreach ($userPermissions->filter(fn ($row) => isset($permissionIds[$row->permission_id], $userIds[$row->model_id]))->chunk(500) as $chunk) {
                DB::table('model_has_permissions')->insertOrIgnore($chunk->map(fn ($row) => [
                    'permission_id' => $permissionIds[$row->permission_id],
                    'model_type' => self::USER_MODEL,
                    'model_id' => $row->model_id,
                ])->all());
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->info("Imported {$users->count()} users from OzBays.");

        return self::SUCCESS;
    }

    /**
     * Rows from an OzBays table, keeping only the columns OzSystems also has (OzBays may have extras).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(ConnectionInterface $source, string $sourceTable, string $localTable): Collection
    {
        $columns = array_values(array_intersect(
            Schema::connection($source->getName())->getColumnListing($sourceTable),
            Schema::getColumnListing($localTable),
        ));

        // Sign-in tokens belong to one site only
        $columns = array_values(array_diff($columns, ['remember_token']));

        return $source->table($sourceTable)->select($columns)->get()->map(fn ($row) => (array) $row);
    }
}
