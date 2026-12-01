@extends('layouts.app')

@section('title', $email->exists ? $email->subject : 'New email')
@section('container-class', 'container-narrow')

@php
    $sent = $email->isSent();
    $audience = old('audience', $email->role_ids === null ? 'all' : 'roles');
    $chosen = array_map('intval', (array) old('roles', $email->role_ids ?? []));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $email->exists ? $email->subject : 'New email' }}</h1>
            <p><a href="{{ route('admin.emails.index') }}">&larr; All emails</a></p>
        </div>
        @if ($email->exists)
            <a href="{{ route('admin.emails.preview', $email) }}" target="_blank" rel="noopener" class="btn btn-ghost">Preview</a>
        @endif
    </div>

    @unless ($mailReady)
        <div class="flash flash-error" role="alert" style="margin:0 0 1.25rem">Email is not set up here, so nothing will really be delivered. Fill in the MAIL_ settings in .env.</div>
    @endunless

    @if ($sent)
        <section class="card">
            <div class="card-head"><h2>{{ $email->status() }}</h2><p>To {{ $email->audienceName() }}, {{ $email->sent_at->format('j M Y, H:i') }}Z</p></div>
            <div class="card-body">
                <dl class="details">
                    @foreach (['sent' => 'Sent', 'waiting' => 'Waiting', 'skipped' => 'Skipped', 'failed' => 'Failed'] as $status => $label)
                        <div><dt>{{ $label }}</dt><dd>{{ $statuses[$status] ?? 0 }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </section>
    @else
        <form method="POST" action="{{ $email->exists ? route('admin.emails.update', $email) : route('admin.emails.store') }}">
            @csrf
            @if ($email->exists) @method('PUT') @endif

            <section class="card">
                <div class="card-head"><h2>Email</h2><p>The banner, "Hello" with their first name, and the footer are added for you.</p></div>
                <div class="card-body">
                    <div class="field">
                        <label for="subject">Subject</label>
                        <input type="text" id="subject" name="subject" maxlength="150" required value="{{ old('subject', $email->subject) }}">
                        @error('subject') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field" style="margin-bottom:0">
                        <label for="body">Content</label>
                        <textarea id="body" name="body" rows="14" required maxlength="20000">{{ old('body', $email->body) }}</textarea>
                        <p class="help">Markdown: **bold**, *italic*, ## heading, - list, [link](https://example.org).</p>
                        @error('body') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-head"><h2>Send to</h2></div>
                <div class="card-body">
                    <div class="choices">
                        <label><input type="radio" name="audience" value="all" @checked($audience === 'all')> Everyone</label>
                        <label><input type="radio" name="audience" value="roles" @checked($audience === 'roles')> Selected roles</label>
                    </div>
                    <div class="attributes role-choices" style="margin-top:1rem">
                        @foreach ($roles as $role)
                            <label class="attribute">
                                <input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked(in_array($role->id, $chosen, true))>
                                <span><strong>{{ $role->name }}</strong></span>
                            </label>
                        @endforeach
                    </div>
                    @error('roles') <p class="field-error">{{ $message }}</p> @enderror

                    <div class="toggle-row" style="margin-top:1.25rem">
                        <div>
                            <strong id="essential-label">Essential email</strong>
                            <span class="desc">Also goes to people who have not turned announcements on. Only for things they need to know, such as changes to their account or our privacy policy.</span>
                        </div>
                        <label class="switch">
                            <input type="hidden" name="essential" value="0">
                            <input type="checkbox" name="essential" value="1" aria-labelledby="essential-label" @checked(old('essential', $email->essential))>
                            <span></span>
                        </label>
                    </div>
                </div>
            </section>

            <div class="form-actions" style="position:static;margin-bottom:1.25rem"><button type="submit" class="btn btn-primary">Save draft</button></div>
        </form>
    @endif

    @if ($email->exists)
        <section class="card">
            <div class="card-head"><h2>Send a test</h2><p>Sends the saved email to any address, using your first name.</p></div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.emails.test', $email) }}" class="filters" style="margin:0">
                    @csrf
                    <input type="email" name="address" required aria-label="Test address" placeholder="you@example.org" value="{{ old('address', auth()->user()->email) }}">
                    <button type="submit" class="btn btn-ghost">Send test</button>
                </form>
                @error('address') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </section>
    @endif

    @if ($email->exists && ! $sent)
        <section class="card">
            <div class="card-head"><h2>Send it</h2><p>Goes out as last saved. It cannot be changed or stopped after this.</p></div>
            <div class="card-body discord-account">
                <div class="who">
                    <strong>{{ $count }} {{ Str::plural('person', $count) }} ({{ $email->audienceName() }})</strong>
                    <span>
                        @if ($unsubscribed) {{ $unsubscribed }} left out, as they have not turned announcements on. @endif
                        @if ($noAddress) {{ $noAddress }} left out, with no email address. @endif
                    </span>
                </div>
                <div class="actions">
                    <form method="POST" action="{{ route('admin.emails.send', $email) }}" onsubmit="return confirm('Send this to {{ $count }} {{ Str::plural('person', $count) }}? Unsaved changes are not included.')">
                        @csrf
                        <input type="hidden" name="count" value="{{ $count }}">
                        <button type="submit" class="btn btn-primary" @disabled($count === 0)>Send to {{ $count }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.emails.destroy', $email) }}" onsubmit="return confirm('Delete this draft?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">Delete draft</button>
                    </form>
                </div>
            </div>
        </section>
    @endif
@endsection
