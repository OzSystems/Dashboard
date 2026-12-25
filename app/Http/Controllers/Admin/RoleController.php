<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Support\RoleOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;

/**
 * Roles are made and edited here. Attributes (permissions) are only made in migrations - see App\Support\Attributes.
 */
class RoleController extends Controller
{
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Role::with('permissions')->withCount('users')->orderBy('position')->orderBy('id')->get(),
            'attributeCount' => Permission::count(),
        ]);
    }

    public function order(Request $request): RedirectResponse
    {
        $data = $request->validate(['order' => 'required|array', 'order.*' => 'required|integer|distinct']);
        $order = array_map('intval', array_values($data['order']));

        if (Role::pluck('id')->sort()->values()->all() !== collect($order)->sort()->values()->all()) {
            return redirect()->route('admin.roles.index')->with('error', 'The roles have changed since you opened this page, so the order was not saved. Please try again.');
        }

        RoleOrder::save($order);
        Log::info("Role order saved by {$request->user()->id}");

        return redirect()->route('admin.roles.index')->with('success', 'Role order saved.');
    }

    public function create(): View
    {
        return $this->form(new Role);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Role(['guard_name' => 'web']));
    }

    public function edit(Request $request, Role $role): View
    {
        abort_unless($request->user()->canManageRole($role), 403);

        return $this->form($role);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()->canManageRole($role), 403);

        return $this->save($request, $role);
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()->canManageRole($role), 403);

        if (in_array($role->name, User::BUILT_IN_ROLES, true)) {
            return back()->with('error', "{$role->name} is a built-in role and cannot be deleted.");
        }

        // Also leaves the Discord sync time to take the Discord role off them, which it cannot do once this is gone
        if ($role->users()->exists()) {
            return back()->with('error', "Remove {$role->name} from everyone who has it before deleting it.");
        }

        $role->delete();
        Log::info("Role {$role->name} deleted by {$request->user()->id}");

        return redirect()->route('admin.roles.index')->with('success', "{$role->name} deleted.");
    }

    private function form(Role $role): View
    {
        return view('admin.roles.form', [
            'role' => $role,
            'builtIn' => in_array($role->name, User::BUILT_IN_ROLES, true),
            'groups' => $this->attributes()->groupBy(fn (Permission $attribute) => $attribute->group ?? 'Other'),
            'selected' => $role->exists ? $role->permissions->pluck('id')->all() : [],
        ]);
    }

    private function save(Request $request, Role $role): RedirectResponse
    {
        $builtIn = in_array($role->name, User::BUILT_IN_ROLES, true);

        // One on each line, though commas and spaces do too
        $request->merge([
            'discord_role_ids' => collect(preg_split('/[\s,]+/', implode(' ', (array) $request->input('discord_role_ids'))))->filter()->unique()->values()->all(),
        ]);

        $data = $request->validate([
            'name' => [Rule::requiredIf(! $builtIn), 'string', 'max:50', Rule::unique('roles', 'name')->ignore($role->id)],
            'description' => 'nullable|string|max:255',
            // Roles can share a Discord role, but not one given to everyone who signs in to a site
            'discord_role_ids' => 'array|max:10',
            'discord_role_ids.*' => ['string', 'regex:/^\d{17,20}$/', Rule::unique('sites', 'discord_role_id')],
            'divisions' => 'array',
            'divisions.*' => ['string', Rule::in(array_keys(config('ozsystems.divisions')))],
            'attributes' => 'array',
            'attributes.*' => 'integer|exists:permissions,id',
        ], [
            'discord_role_ids.max' => 'A role can give up to 10 Discord roles.',
            'discord_role_ids.*.regex' => 'A Discord role ID is a 17 to 20 digit number (":input" is not).',
            'discord_role_ids.*.unique' => 'Discord role :input is already used by a site.',
        ]);

        $user = $request->user();
        $role->fill(['description' => $data['description'] ?? null]);

        if (! $builtIn) {
            $role->name = $data['name'];
        }

        // Only Lead Developers choose the divisions, and the Discord roles, as they could include one with power over
        // the Discord server
        if ($user->isLeadDeveloper()) {
            $role->discord_role_ids = ($data['discord_role_ids'] ?? []) ?: null;
            $role->divisions = array_values(array_unique($data['divisions'] ?? [])) ?: null;
        }

        $new = collect($data['attributes'] ?? [])->map(fn ($id) => (int) $id);
        $current = $role->exists ? $role->permissions->pluck('id') : collect();
        $changed = $new->diff($current)->merge($current->diff($new));

        // Nobody can hand out (or take away) an attribute they do not have themselves
        foreach ($this->attributes()->whereIn('id', $changed) as $attribute) {
            abort_unless($user->can($attribute->name) && $user->holdsInDivisions([$attribute->name], $role->divisions ?? []), 403);
        }

        DB::transaction(function () use ($role, $new) {
            $role->save();

            if ($role->wasRecentlyCreated) {
                RoleOrder::add($role);
            }

            // Lead Developer always has everything
            $role->syncPermissions($role->name === User::LEAD_ROLE ? $this->attributes() : $new->all());
        });

        Log::info("Role {$role->name} saved by {$user->id}");

        return redirect()->route('admin.roles.index')->with('success', "{$role->name} saved.");
    }

    /** @return Collection<int, Permission> */
    private function attributes(): Collection
    {
        return Permission::orderBy('group')->orderBy('name')->get();
    }
}
