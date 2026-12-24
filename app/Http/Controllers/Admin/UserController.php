<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\User;
use App\Services\DiscordRoleSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /** Stand-in addresses OzBays gave people whose email VATSIM did not share. Not theirs, so never copied. */
    private const PLACEHOLDER_EMAILS = ['no-reply@ganderoceanic.ca'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $roleId = (int) $request->query('role');
        $sites = Site::orderBy('name')->get();
        $project = (string) $request->query('project');
        $project = $project === 'none' || $sites->contains('key', $project) ? $project : '';

        $users = User::with(['roles', 'userPreferences', 'sites' => fn ($query) => $query->orderBy('name')])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('id', 'like', "{$search}%")
                ->orWhereRaw("concat(coalesce(fname, ''), ' ', coalesce(lname, '')) like ?", ["%{$search}%"])
                ->orWhere('discord_username', 'like', "%{$search}%")))
            ->when($roleId, fn ($query) => $query->whereHas('roles', fn ($query) => $query->where('roles.id', $roleId)))
            ->when($project === 'none', fn ($query) => $query->whereDoesntHave('sites'))
            ->when($project !== '' && $project !== 'none', fn ($query) => $query->whereHas('sites', fn ($query) => $query->where('sites.key', $project)))
            ->orderByDesc('last_seen')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => Role::orderBy('position')->orderBy('id')->get(),
            'search' => $search,
            'roleId' => $roleId,
            'sites' => $sites,
            'project' => $project,
        ]);
    }

    /**
     * Addresses for the Lead Developer to paste into an email app: everyone with emails turned on, or with
     * ?who=all, every active account - for things people need to know, such as changes to the privacy policy.
     */
    public function emails(Request $request): JsonResponse
    {
        abort_unless($request->user()->isLeadDeveloper(), 403);
        $all = $request->validate(['who' => 'required|in:subscribed,all'])['who'] === 'all';

        $emails = User::query()
            ->where('deleted', false)
            ->whereNull('suspended_at')
            ->unless($all, fn ($query) => $query->where('gdpr_subscribed_emails', '>', 0))
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->whereNotIn('email', self::PLACEHOLDER_EMAILS)
            ->orderBy('id')
            ->pluck('email')
            ->map(fn (string $email) => trim($email))
            ->filter(fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique(fn (string $email) => strtolower($email))
            ->values();

        Log::info("{$emails->count()} email addresses (".($all ? 'all users' : 'emails on').") copied by {$request->user()->id}");

        return response()->json(['emails' => $emails])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, User $user): View
    {
        $user->load(['roles.permissions', 'userPreferences', 'sites' => fn ($query) => $query->orderBy('name')]);

        return view('admin.users.show', [
            'user' => $user,
            'assignableRoles' => Role::with('permissions')->whereNotIn('id', $user->roles->pluck('id'))->orderBy('position')->orderBy('id')->get()
                ->filter(fn (Role $role) => $request->user()->canManageRole($role)),
        ]);
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        $this->authorizeSuspending($request, $user);

        $user->forceFill(['suspended_at' => now(), 'sessions_valid_from' => now(), 'remember_token' => Str::random(60)])->save();
        Log::info("{$user->id} suspended by {$request->user()->id}");

        return back()->with('success', "{$user->fullName('FL')} suspended. Other sites follow within a few minutes.");
    }

    public function unsuspend(Request $request, User $user): RedirectResponse
    {
        $this->authorizeSuspending($request, $user);

        $user->forceFill(['suspended_at' => null])->save();
        Log::info("{$user->id} unsuspended by {$request->user()->id}");

        return back()->with('success', "{$user->fullName('FL')} is no longer suspended.");
    }

    /** Not yourself, and nobody more powerful than you. */
    private function authorizeSuspending(Request $request, User $user): void
    {
        abort_if($user->is($request->user()), 403);
        abort_unless($user->roles->every(fn (Role $role) => $request->user()->canManageRole($role)), 403);
    }

    public function assignRole(Request $request, User $user, DiscordRoleSync $discord): RedirectResponse
    {
        $data = $request->validate(['role' => 'required|integer|exists:roles,id']);
        $role = Role::findOrFail($data['role']);

        abort_unless($request->user()->canManageRole($role), 403);

        $user->assignRole($role);
        $discord->syncMemberSoon($user);
        Log::info("Role {$role->name} given to {$user->id} by {$request->user()->id}");

        return back()->with('success', "{$role->name} given to {$user->fullName('FL')}.");
    }

    public function removeRole(Request $request, User $user, Role $role, DiscordRoleSync $discord): RedirectResponse
    {
        abort_unless($request->user()->canManageRole($role), 403);

        if ($role->name === User::LEAD_ROLE && User::role($role)->whereKeyNot($user->id)->doesntExist()) {
            return back()->with('error', 'There has to be at least one Lead Developer.');
        }

        $user->removeRole($role);
        $discord->syncMemberSoon($user);
        Log::info("Role {$role->name} removed from {$user->id} by {$request->user()->id}");

        return back()->with('success', "{$role->name} removed from {$user->fullName('FL')}.");
    }
}
