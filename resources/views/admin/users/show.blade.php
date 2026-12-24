@extends('layouts.app')

@section('title', $user->fullName('FLC'))
@section('container-class', 'container-narrow')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $user->fullName('FLC') }}</h1>
            <p><a href="{{ route('admin.users.index') }}">&larr; All users</a></p>
        </div>
    </div>

    <section class="card">
        <div class="card-head"><h2>Account</h2></div>
        <div class="card-body">
            <dl class="details">
                <div><dt>CID</dt><dd>{{ $user->id }}</dd></div>
                <div><dt>Name</dt><dd>{{ trim($user->fname.' '.$user->lname) }}</dd></div>
                <div><dt>Status</dt><dd>{{ $user->suspended_at ? 'Suspended' : ($user->deleted ? 'Inactive' : 'Active') }}</dd></div>
                <div><dt>Discord</dt><dd>{{ $user->discord_username ?? 'Not linked' }}</dd></div>
                <div><dt>Discord member</dt><dd>{{ $user->discord_member ? 'Yes' : 'No' }}</dd></div>
                <div><dt>Email subscribed</dt><dd>{{ $user->gdpr_subscribed_emails ? 'Yes' : 'No' }}</dd></div>
                <div><dt>Last seen</dt><dd>{{ $user->last_seen ? $user->last_seen->format('j M Y, H:i').'Z' : 'Never' }}</dd></div>
                <div><dt>Joined</dt><dd>{{ $user->created_at?->format('j M Y') ?? 'Unknown' }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="card">
        <div class="card-head">
            <h2>Projects</h2>
            <p>The sites they have signed in to with OzSystems.</p>
        </div>
        @if ($user->sites->isEmpty())
            <div class="card-body">None yet.</div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Project</th><th>First signed in</th><th>Last signed in</th></tr></thead>
                    <tbody>
                        @foreach ($user->sites as $site)
                            <tr>
                                <td>{{ $site->name }}</td>
                                @foreach ([$site->pivot->first_signed_in_at, $site->pivot->last_signed_in_at] as $at)
                                    <td>{{ $at ? Illuminate\Support\Carbon::parse($at)->format('j M Y, H:i').'Z' : 'Unknown' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if (auth()->user()->can('suspend users') && ! $user->is(auth()->user()) && $user->roles->every(fn ($role) => auth()->user()->canManageRole($role)))
        <section class="card">
            <div class="card-body discord-account">
                <div class="who">
                    <strong>{{ $user->suspended_at ? 'This account is suspended' : 'Suspend this account' }}</strong>
                    <span>Suspending signs them out of every site within a few minutes and stops them signing in.</span>
                </div>
                <form method="POST" action="{{ route($user->suspended_at ? 'admin.users.unsuspend' : 'admin.users.suspend', $user) }}" onsubmit="return confirm('Are you sure?')">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm">{{ $user->suspended_at ? 'Lift suspension' : 'Suspend' }}</button>
                </form>
            </div>
        </section>
    @endif

    <section class="card">
        <div class="card-head">
            <h2>Roles</h2>
            <p>You can only give and remove roles whose attributes you have yourself.</p>
        </div>
        <div class="card-body">
            <div class="badges">
                @forelse ($user->sortedRoles() as $role)
                    <span class="badge">
                        {{ $role->name }}
                        @if (auth()->user()->can('edit user data') && auth()->user()->canManageRole($role))
                            <form method="POST" action="{{ route('admin.users.roles.remove', [$user, $role]) }}" onsubmit="return confirm('Remove this role?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" aria-label="Remove {{ $role->name }}">&times;</button>
                            </form>
                        @endif
                    </span>
                @empty
                    <span>No roles.</span>
                @endforelse
            </div>

            @can('edit user data')
                @if ($assignableRoles->isNotEmpty())
                    <form method="POST" action="{{ route('admin.users.roles.assign', $user) }}" class="filters" style="margin: 1.25rem 0 0">
                        @csrf
                        <select name="role" required aria-label="Role to give">
                            <option value="" disabled selected>Select a role</option>
                            @foreach ($assignableRoles as $role)
                                <option value="{{ $role->id }}">{{ $role->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-primary">Give role</button>
                    </form>
                    @error('role') <p class="field-error">{{ $message }}</p> @enderror
                @endif
            @endcan
        </div>
    </section>
@endsection
