@extends('layouts.app')

@section('title', $role->exists ? 'Edit role' : 'New role')
@section('container-class', 'container-narrow')

@php
    $isLead = $role->name === App\Models\User::LEAD_ROLE;
    $limited = Illuminate\Support\Arr::flatten(config('ozsystems.division_attributes'));
    $checked = old('_token') ? array_map('intval', (array) old('attributes', [])) : $selected;
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $role->exists ? $role->name : 'New role' }}</h1>
            <p><a href="{{ route('admin.roles.index') }}">&larr; All roles</a></p>
        </div>
    </div>

    <form method="POST" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}">
        @csrf
        @if ($role->exists) @method('PUT') @endif

        <section class="card">
            <div class="card-head"><h2>Details</h2></div>
            <div class="card-body">
                <div class="field">
                    <label for="name">Name</label>
                    <input type="text" id="name" name="name" maxlength="50" value="{{ old('name', $role->name) }}" {{ $builtIn ? 'readonly' : 'required' }}>
                    @if ($builtIn) <p class="help">Built-in roles keep their name, as the sites refer to it.</p> @endif
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="description">Description</label>
                    <input type="text" id="description" name="description" maxlength="255" value="{{ old('description', $role->description) }}">
                    @error('description') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field" style="margin-bottom:0">
                    <label for="discord_role_ids">Discord role IDs</label>
                    <textarea id="discord_role_ids" name="discord_role_ids" rows="3" @disabled(! auth()->user()->isLeadDeveloper())>{{ implode("\n", (array) old('discord_role_ids', $role->discord_role_ids)) }}</textarea>
                    <p class="help">One on each line. Members get all of them at the next sync (every 10 minutes), and roles can share one. Only Lead Developers can change them. If you take one off here that no other role gives, members keep it until it is taken off in Discord.</p>
                    @foreach (array_unique([...$errors->get('discord_role_ids'), ...Illuminate\Support\Arr::flatten($errors->get('discord_role_ids.*'))]) as $message)
                        <p class="field-error">{{ $message }}</p>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Divisions</h2>
                @if ($isLead) <p>Lead Developer always has every division.</p> @endif
            </div>
            <div class="card-body">
                <div class="attributes">
                    @foreach (config('ozsystems.divisions') as $division => $divisionName)
                        <label class="attribute">
                            <input type="checkbox" name="divisions[]" value="{{ $division }}"
                                   @checked($isLead || in_array($division, old('_token') ? (array) old('divisions', []) : ($role->divisions ?? []), true))
                                   @disabled($isLead || ! auth()->user()->isLeadDeveloper())>
                            <span>
                                <strong>{{ $division }}</strong>
                                <span class="desc">{{ $divisionName }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <p class="help">Attributes marked "By division" only work for airports in the divisions ticked here. With none ticked, they do nothing. Only Lead Developers can change them.</p>
                @error('divisions.*') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </section>

        @foreach ($groups as $group => $attributes)
            <section class="card">
                <div class="card-head">
                    <h2>{{ $group }} attributes</h2>
                    @if ($isLead) <p>Lead Developer always has every attribute.</p> @endif
                </div>
                <div class="card-body attributes">
                    @foreach ($attributes as $attribute)
                        @php($locked = $isLead || ! auth()->user()->can($attribute->name))
                        <label class="attribute">
                            <input type="checkbox" name="attributes[]" value="{{ $attribute->id }}"
                                   @checked($isLead || in_array($attribute->id, $checked, true)) @disabled($locked)>
                            <span>
                                <strong>{{ $attribute->name }}</strong>
                                <span class="desc">{{ $attribute->description }}{{ in_array($attribute->name, $limited, true) ? ' (By division)' : '' }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach
        @error('attributes.*') <p class="field-error">{{ $message }}</p> @enderror

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save role</button>
        </div>
    </form>

    @if ($role->exists && ! $builtIn)
        <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" onsubmit="return confirm('Delete this role?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-sm">Delete role</button>
        </form>
    @endif
@endsection
