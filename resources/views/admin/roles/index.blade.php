@extends('layouts.app')

@section('title', 'Roles')

@section('content')
    <div class="page-head">
        <div>
            <h1>Roles</h1>
            <p>Each role is a set of attributes, which decide what its members can do. Most senior first: drag to reorder.</p>
        </div>
        <a href="{{ route('admin.roles.create') }}" class="btn btn-primary">New role</a>
    </div>

    <form method="POST" action="{{ route('admin.roles.order') }}" id="role-order">
    @csrf
    @method('PUT')
    <div class="card table-wrap">
        <table class="table">
            <thead>
                <tr><th>Order</th><th>Role</th><th>Members</th><th>Attributes</th><th>Divisions</th><th>Discord roles</th><th><span aria-label="Actions"></span></th></tr>
            </thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr draggable="true" data-id="{{ $role->id }}" data-name="{{ $role->name }}">
                        <td>
                            <input type="hidden" name="order[]" value="{{ $role->id }}">
                            <div class="order-controls">
                                <span class="grip" aria-hidden="true">&#10303;</span>
                                <button type="button" data-move="up" aria-label="Move {{ $role->name }} up">&uarr;</button>
                                <button type="button" data-move="down" aria-label="Move {{ $role->name }} down">&darr;</button>
                            </div>
                        </td>
                        <td>
                            <strong>{{ $role->name }}</strong>
                            @if ($role->description) <span class="desc">{{ $role->description }}</span> @endif
                        </td>
                        <td>{{ $role->users_count }}</td>
                        <td>{{ $role->name === App\Models\User::LEAD_ROLE ? 'All' : $role->permissions->count().' of '.$attributeCount }}</td>
                        <td>{{ $role->name === App\Models\User::LEAD_ROLE ? 'All' : (implode(', ', $role->divisions ?? []) ?: 'None') }}</td>
                        <td>
                            @forelse ($role->discord_role_ids ?? [] as $discordRoleId)
                                <div>{{ $discordRoleId }}</div>
                            @empty
                                None
                            @endforelse
                        </td>
                        <td>
                            @if (auth()->user()->canManageRole($role))
                                <a href="{{ route('admin.roles.edit', $role) }}">Edit</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <span class="order-status sr-only" role="status"></span>
    <div class="form-actions order-bar" hidden>
        <button type="button" class="btn btn-ghost" data-reset>Undo changes</button>
        <button type="submit" class="btn btn-primary">Save order</button>
    </div>
    </form>

    <script src="{{ asset('js/role-order.js') }}?v={{ @filemtime(public_path('js/role-order.js')) }}"></script>
@endsection
