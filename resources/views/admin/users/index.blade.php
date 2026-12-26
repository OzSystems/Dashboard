@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <div class="page-head">
        <div>
            <h1>Users</h1>
            <p>{{ $users->total() }} {{ Str::plural('account', $users->total()) }}{{ $search !== '' || $roleId || $project !== '' ? ' found' : '' }}, most recently seen first.</p>
        </div>
        @if (auth()->user()->isLeadDeveloper())
            <div class="copy-emails">
                <div class="copy-emails-buttons">
                    <button type="button" class="btn btn-ghost" data-copy-emails="{{ route('admin.users.emails', ['who' => 'subscribed']) }}"
                        data-confirm="Copy the email addresses of everyone who has emails turned on?">Copy emails (emails on)</button>
                    <button type="button" class="btn btn-ghost" data-copy-emails="{{ route('admin.users.emails', ['who' => 'all']) }}"
                        data-confirm="Copy the email addresses of ALL users, including people who have turned emails off?&#10;&#10;Only use these for things everyone needs to know, such as changes to their account or the privacy policy.">Copy all emails</button>
                </div>
                <textarea id="copied-emails" class="copied-emails" rows="4" readonly hidden aria-label="Email addresses"></textarea>
            </div>
        @endif
    </div>

    <form method="GET" class="filters" role="search">
        <input type="text" name="search" value="{{ $search }}" placeholder="Search by CID, name or Discord" aria-label="Search users">
        <select name="role" aria-label="Role">
            <option value="">All roles</option>
            @foreach ($roles as $role)
                <option value="{{ $role->id }}" @selected($role->id === $roleId)>{{ $role->name }}</option>
            @endforeach
        </select>
        <select name="project" aria-label="Project">
            <option value="">All projects</option>
            @foreach ($sites as $site)
                <option value="{{ $site->key }}" @selected($site->key === $project)>{{ $site->name }}</option>
            @endforeach
            <option value="none" @selected($project === 'none')>No projects</option>
        </select>
        <button type="submit" class="btn btn-ghost">Search</button>
    </form>

    <div class="card table-wrap">
        <table class="table">
            <thead>
                <tr><th>CID</th><th>Name</th><th>Roles</th><th>Projects</th><th>Discord</th><th>Last seen</th><th><span aria-label="Actions"></span></th></tr>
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
                        <td>
                            <div class="project-icons">
                                @foreach ($user->sites as $site)
                                    @if ($logo = config("ozsystems.projects.{$site->key}.logo"))
                                        <img src="{{ asset($logo) }}" class="project-icon" width="26" height="26" alt="{{ $site->name }}" title="{{ $site->name }}">
                                    @else
                                        <span class="badge">{{ $site->name }}</span>
                                    @endif
                                @endforeach
                            </div>
                        </td>
                        <td>
                            @if ($user->hasDiscord())
                                <span class="discord-state">
                                    <span class="linked" role="img" aria-label="Linked" title="{{ $user->discord_username ?? 'Linked' }}">&#10003;</span>
                                    {{-- A person: solid in the server, crossed out when not --}}
                                    @if ($user->discord_member)
                                        <svg class="in-server" viewBox="0 0 20 20" role="img" aria-label="In the server"><title>In the server</title><circle cx="10" cy="6" r="3.6"/><path d="M3 17c0-3.6 3-5.8 7-5.8s7 2.2 7 5.8z"/></svg>
                                    @else
                                        <svg class="not-in-server" viewBox="0 0 20 20" role="img" aria-label="Not in the server"><title>Not in the server</title><circle cx="10" cy="6" r="3"/><path d="M3.6 16.5c0-3 2.6-4.9 6.4-4.9s6.4 1.9 6.4 4.9zM2.5 2.5l15 15"/></svg>
                                    @endif
                                </span>
                            @else
                                <span class="not-linked" role="img" aria-label="Not linked" title="Not linked">&#10007;</span>
                            @endif
                        </td>
                        <td>{{ $user->last_seen ? $user->last_seen->format('j M Y, H:i').'Z' : 'Never' }}</td>
                        <td>
                            @can('view user data')
                                <a href="{{ route('admin.users.show', $user) }}">View</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">No users found.</td></tr>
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

    @if (auth()->user()->isLeadDeveloper())
        <script src="{{ asset('js/copy-emails.js') }}?v={{ @filemtime(public_path('js/copy-emails.js')) }}"></script>
    @endif
@endsection
