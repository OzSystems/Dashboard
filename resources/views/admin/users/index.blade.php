@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <div class="page-head">
        <div>
            <h1>Users</h1>
            <p>{{ $users->total() }} {{ Str::plural('account', $users->total()) }}{{ $search !== '' || $roleId ? ' found' : '' }}, most recently seen first.</p>
        </div>
    </div>

    <form method="GET" class="filters" role="search">
        <input type="text" name="search" value="{{ $search }}" placeholder="Search by CID, name or Discord" aria-label="Search users">
        <select name="role" aria-label="Role">
            <option value="">All roles</option>
            @foreach ($roles as $role)
                <option value="{{ $role->id }}" @selected($role->id === $roleId)>{{ $role->name }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-ghost">Search</button>
    </form>

    <div class="card table-wrap">
        <table class="table">
            <thead>
                <tr><th>CID</th><th>Name</th><th>Roles</th><th>Discord</th><th>Last seen</th><th><span aria-label="Actions"></span></th></tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td>{{ $user->id }}</td>
                        <td>{{ $user->fullName('FL') }}</td>
                        <td>
                            <div class="badges">
                                @forelse ($user->sortedRoles() as $role)
                                    <span class="badge badge-muted">{{ $role->name }}</span>
                                @empty
                                    <span class="desc">No role</span>
                                @endforelse
                            </div>
                        </td>
                        <td>{{ $user->discord_username ?? 'Not linked' }}</td>
                        <td>{{ $user->last_seen ? $user->last_seen->format('j M Y, H:i').'Z' : 'Never' }}</td>
                        <td>
                            @can('view user data')
                                <a href="{{ route('admin.users.show', $user) }}">View</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">No users found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($users->hasPages())
        <nav class="pager" aria-label="Pages">
            <span>@if ($users->previousPageUrl()) <a href="{{ $users->previousPageUrl() }}">&larr; Previous</a> @endif</span>
            <span>Page {{ $users->currentPage() }} of {{ $users->lastPage() }}</span>
            <span>@if ($users->nextPageUrl()) <a href="{{ $users->nextPageUrl() }}">Next &rarr;</a> @endif</span>
        </nav>
    @endif
@endsection
