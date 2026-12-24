@extends('layouts.app')

@section('title', $site->exists ? $site->name : 'Add site')
@section('container-class', 'container-narrow')

@php
    $redirects = old('redirect_uris', $site->client?->redirect_uris ?? []);
    $redirectErrors = collect($errors->get('redirect_uris'))->merge(collect($errors->get('redirect_uris.*'))->flatten())->unique();
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $site->exists ? $site->name : 'Add site' }}</h1>
            <p><a href="{{ route('admin.sites.index') }}">&larr; All sites</a></p>
        </div>
    </div>

    @if (session('secret'))
        <section class="card">
            <div class="card-head">
                <h2>Copy this secret now</h2>
                <p>It is only shown once. Put it in the site's .env file, and never in its code.</p>
            </div>
            <div class="card-body"><code class="secret">{{ session('secret') }}</code></div>
        </section>
    @endif

    <form method="POST" action="{{ $site->exists ? route('admin.sites.update', $site) : route('admin.sites.store') }}">
        @csrf
        @if ($site->exists) @method('PUT') @endif

        <section class="card">
            <div class="card-head"><h2>Details</h2></div>
            <div class="card-body">
                <div class="field">
                    <label for="name">Name</label>
                    <input type="text" id="name" name="name" maxlength="50" required value="{{ old('name', $site->name) }}">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="key">Key</label>
                    <input type="text" id="key" name="key" maxlength="30" value="{{ old('key', $site->key) }}" {{ $site->exists ? 'readonly' : 'required' }}>
                    <p class="help">Such as ozbays. The site is sent the attributes whose group has this name.</p>
                    @error('key') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                @if ($site->exists)
                    <div class="field">
                        <label for="client_id">Client ID</label>
                        <input type="text" id="client_id" readonly value="{{ $site->client_id }}">
                    </div>
                @endif
                <div class="field">
                    <label for="redirect_uris">Callback addresses</label>
                    <textarea id="redirect_uris" name="redirect_uris" rows="3" required>{{ implode("\n", (array) $redirects) }}</textarea>
                    <p class="help">One on each line. People are only ever sent back to exactly these.</p>
                    @foreach ($redirectErrors as $message) <p class="field-error">{{ $message }}</p> @endforeach
                </div>
                <div class="field" style="margin-bottom:0">
                    <label for="members">Accounts it receives</label>
                    <select id="members" name="members">
                        <option value="{{ App\Models\Site::MEMBERS_SIGNED_IN }}" @selected(old('members', $site->members) === App\Models\Site::MEMBERS_SIGNED_IN)>Only people who have signed in to it</option>
                        <option value="{{ App\Models\Site::MEMBERS_ALL }}" @selected(old('members', $site->members) === App\Models\Site::MEMBERS_ALL)>Every account</option>
                    </select>
                    @error('members') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field" style="margin-top:1.25rem;margin-bottom:0">
                    <label for="discord_role_id">Discord role ID</label>
                    <input type="text" id="discord_role_id" name="discord_role_id" inputmode="numeric" value="{{ old('discord_role_id', $site->discord_role_id) }}" @disabled(! auth()->user()->isLeadDeveloper())>
                    <p class="help">Everyone who has signed in to this site gets this Discord role: straight away on their first sign-in, and otherwise at the next sync (every 10 minutes). Only Lead Developers can change it. If you change or clear it, members keep the old Discord role until it is taken off in Discord.</p>
                    @error('discord_role_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        @if ($site->exists)
            <section class="card">
                <div class="card-body">
                    <div class="toggle-row">
                        <div>
                            <strong id="enabled-label">Connected</strong>
                            <span class="desc">Turning this off stops new sign-ins and syncing to the site straight away.</span>
                        </div>
                        <label class="switch">
                            <input type="hidden" name="enabled" value="0">
                            <input type="checkbox" name="enabled" value="1" aria-labelledby="enabled-label" @checked(old('enabled', $site->enabled))>
                            <span></span>
                        </label>
                    </div>
                </div>
            </section>
        @endif

        <div class="form-actions"><button type="submit" class="btn btn-primary">Save site</button></div>
    </form>

    @if ($site->exists)
        <form method="POST" action="{{ route('admin.sites.secret', $site) }}" onsubmit="return confirm('Make a new secret? The site cannot sign anyone in until it has the new one.')">
            @csrf
            <button type="submit" class="btn btn-danger btn-sm">Make a new secret</button>
        </form>
    @endif
@endsection
