@extends('layouts.app')

@section('title', 'Sites')

@section('content')
    <div class="page-head">
        <div>
            <h1>Sites</h1>
            <p>Sites that sign people in through OzSystems.</p>
        </div>
        <a href="{{ route('admin.sites.create') }}" class="btn btn-primary">Add site</a>
    </div>

    <div class="card table-wrap">
        <table class="table">
            <thead>
                <tr><th>Site</th><th>Status</th><th>Receives</th><th>Signed in here</th><th>Discord role</th><th>Last sync</th><th><span aria-label="Actions"></span></th></tr>
            </thead>
            <tbody>
                @forelse ($sites as $site)
                    <tr>
                        <td><strong>{{ $site->name }}</strong> <span class="desc">{{ $site->key }}</span></td>
                        <td><span class="badge {{ $site->enabled ? '' : 'badge-muted' }}">{{ $site->enabled ? 'On' : 'Off' }}</span></td>
                        <td>{{ $site->members === App\Models\Site::MEMBERS_ALL ? 'Every account' : 'People who sign in' }}</td>
                        <td>{{ $site->signed_in_users_count }}</td>
                        <td>{{ $site->discord_role_id ?? 'None' }}</td>
                        <td>{{ $site->last_synced_at?->diffForHumans() ?? 'Never' }}</td>
                        <td><a href="{{ route('admin.sites.edit', $site) }}">Edit</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7">No sites yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
