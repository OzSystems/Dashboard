@extends('layouts.app')

@section('title', 'Your profile')
@section('container-class', 'container-narrow')

@php
    $nameFormats = [
        3 => $user->fname.' '.$user->lname.' - '.$user->id,
        2 => $user->fname.' '.mb_substr((string) $user->lname, 0, 1).' - '.$user->id,
        1 => $user->fname.' - '.$user->id,
        0 => (string) $user->id,
    ];

    // name => [label, description, current value]
    $toggle = fn (string $name, string $label, string $description, $value) => compact('name', 'label', 'description', 'value');

    $sections = [
        'communications' => [
            'title' => 'Emails',
            'intro' => 'Choose which emails OzSystems can send to '.($user->email ?: 'you').'.',
            'toggles' => [
                $toggle('gdpr_subscribed_emails', 'Newsletters & announcements', 'Occasional news from OzSystems about all of our projects.', $user->gdpr_subscribed_emails),
                $toggle('email_feedback', 'Feedback emails', 'OzSystems asking how you find our projects, at most once a month.', $preferences->email_feedback),
            ],
        ],
        'news' => [
            'title' => 'Discord announcements',
            'intro' => $user->hasDiscord() ? 'Choose what you are pinged about in our Discord server.' : 'Link Discord above to be pinged about these in our server.',
            'toggles' => [
                $toggle('news_general', 'General announcements', 'News about OzSystems and all of the Oz projects. Also puts new articles in your OzBays bell menu.', $preferences->news_general),
                $toggle('ozbays_updates', 'OzBays updates', 'Changes to OzBays and its features.', $preferences->ozbays_updates),
                $toggle('ozserver_updates', 'OzServer updates', 'Changes to OzServer and its features.', $preferences->ozserver_updates),
                $toggle('ozpax_updates', 'OzPAX updates', 'Changes to OzPAX and its features.', $preferences->ozpax_updates),
            ],
        ],
    ];
@endphp

@section('content')
    <section class="profile-header">
        @if ($user->discordAvatarUrl())
            <img class="avatar avatar-lg" src="{{ $user->discordAvatarUrl() }}" alt="">
        @else
            <span class="avatar avatar-lg" aria-hidden="true">{{ $user->initials() }}</span>
        @endif
        <div>
            <h1>{{ $user->fname }} {{ $user->lname }}</h1>
            <div class="profile-meta">
                <span>CID <span class="cid">{{ $user->id }}</span></span>
                @if ($role)
                    <span class="badge">{{ $role->name }}</span>
                @endif
                @foreach ($user->sortedRoles()->where('id', '!=', $role?->id) as $otherRole)
                    <span class="badge badge-muted">{{ $otherRole->name }}</span>
                @endforeach
            </div>
        </div>
    </section>

    <section class="card" id="account">
        <div class="card-head">
            <h2>Account details</h2>
            <p>These details come from VATSIM, so change them there. Your name and email update when you sign in, and the rest every 24 hours.{{ $user->vatsim_checked_at ? ' Last updated '.$user->vatsim_checked_at->format('j M Y, H:i').'Z.' : '' }}</p>
        </div>
        <div class="card-body">
            <dl class="details">
                <div><dt>VATSIM CID</dt><dd>{{ $user->id }}</dd></div>
                <div><dt>Name</dt><dd>{{ $user->fname }} {{ $user->lname }}</dd></div>
                <div><dt>Email</dt><dd>{{ $user->email ?: 'Not shared' }}</dd></div>
                @if ($user->vatsim_rating === null)
                    <div><dt>Ratings</dt><dd>Not received from VATSIM yet.</dd></div>
                @else
                    @foreach (['rating' => 'ATC rating', 'pilot_rating' => 'Pilot rating', 'military_rating' => 'Military rating'] as $type => $label)
                        <div><dt>{{ $label }}</dt><dd><span class="badge {{ $user->vatsimRatingBadge($type) }}">{{ $user->vatsimRating($type) ?? 'Unknown' }}</span></dd></div>
                    @endforeach
                    <div><dt>Region</dt><dd>{{ $user->vatsim_region ?? 'None' }}</dd></div>
                    <div><dt>Division</dt><dd>{{ $user->vatsim_division ?? 'None' }}</dd></div>
                    <div><dt>Subdivision</dt><dd>{{ $user->vatsim_subdivision ?? 'None' }}</dd></div>
                    <div><dt>Last rating change</dt><dd>{{ $user->vatsim_rating_changed_at?->format('j M Y') ?? 'None' }}</dd></div>
                    <div><dt>Joined VATSIM</dt><dd>{{ $user->vatsim_registered_at?->format('j M Y') ?? 'Unknown' }}</dd></div>
                @endif
                <div><dt>Joined OzSystems</dt><dd>{{ $user->created_at?->format('j M Y') ?? 'Unknown' }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="card" id="discord">
        <div class="card-head">
            <h2>Discord</h2>
            <p>Link Discord to sign in with it, get your server roles and receive notifications.</p>
        </div>
        <div class="card-body">
            <div class="discord-account">
                @if ($user->hasDiscord())
                    <img class="avatar" style="width:48px;height:48px;" src="{{ $user->discordAvatarUrl() }}" alt="">
                    <div class="who">
                        <strong>{{ $user->discord_username }}</strong>
                        @if ($user->discord_member)
                            <span class="badge badge-success">In the Discord server</span>
                        @else
                            <span>Linked, not in the Discord server yet</span>
                        @endif
                        @unless ($user->hasStoredDiscordAuthorization())
                            <span>Refresh your connection once to keep your server access up to date. Nothing else changes.</span>
                        @endunless
                    </div>
                    <div class="actions">
                        @unless ($user->hasStoredDiscordAuthorization())
                            <a href="{{ route('profile.discord.refresh') }}" class="btn btn-discord btn-sm">Refresh Discord connection</a>
                        @endunless
                        @unless ($user->discord_member)
                            <a href="{{ route('profile.discord.join') }}" class="btn btn-discord btn-sm">Join the server</a>
                        @endunless
                        <form method="POST" action="{{ route('profile.discord.unlink') }}"
                              onsubmit="return confirm('Unlink your Discord account?{{ $user->discord_member ? ' You will also be removed from the Discord server.' : '' }}')">
                            @csrf
                            <button type="submit" class="btn btn-danger btn-sm">Unlink</button>
                        </form>
                    </div>
                @else
                    <div class="who">
                        <strong>No Discord account linked</strong>
                        <span>You will be asked to approve the link on Discord.</span>
                    </div>
                    <div class="actions">
                        <a href="{{ route('profile.discord.link') }}" class="btn btn-discord btn-sm">Link Discord</a>
                    </div>
                @endif
            </div>
        </div>
    </section>

    <form method="POST" action="{{ route('profile.update') }}">
        @csrf
        @method('PUT')

        <section class="card" id="display">
            <div class="card-head">
                <h2>Display name</h2>
                <p>How your name appears on OzBays, OzServer, OzPAX and as your Discord nickname.</p>
            </div>
            <div class="card-body">
                <div class="field" style="margin-bottom:0">
                    <label for="name_format">Name format</label>
                    <select id="name_format" name="name_format">
                        @foreach ($nameFormats as $value => $example)
                            <option value="{{ $value }}" @selected((int) old('name_format', $preferences->name_format) === $value)>{{ $example }}</option>
                        @endforeach
                    </select>
                    <p class="help">Your VATSIM Code of Conduct name format. Choose your CID on its own to keep your name private.</p>
                    @error('name_format') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <div class="card-columns">
        @foreach ($sections as $id => $section)
            <section class="card" id="{{ $id }}">
                <div class="card-head">
                    <h2>{{ $section['title'] }}</h2>
                    <p>{{ $section['intro'] }}</p>
                </div>
                <div class="card-body">
                    @foreach ($section['toggles'] as $item)
                        <div class="toggle-row">
                            <div>
                                <strong id="{{ $item['name'] }}-label">{{ $item['label'] }}</strong>
                                <span class="desc">{{ $item['description'] }}</span>
                                @error($item['name']) <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <label class="switch">
                                <input type="hidden" name="{{ $item['name'] }}" value="0">
                                <input type="checkbox" name="{{ $item['name'] }}" value="1"
                                       aria-labelledby="{{ $item['name'] }}-label"
                                       @checked((bool) old($item['name'], $item['value']))>
                                <span></span>
                            </label>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
        </div>

        @if ($ozbaysUrl = config('ozsystems.projects.ozbays.url'))
            <p class="site-settings-note">Looking for Hoppie messages? That is now in your <a href="{{ rtrim($ozbaysUrl, '/') }}/dashboard/my-settings">OzBays settings</a>.</p>
        @endif

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save changes</button>
        </div>
    </form>

    <section class="card" id="sessions" style="margin-top:1.25rem">
        <div class="card-body discord-account">
            <div class="who">
                <strong>Sign out everywhere</strong>
                <span>Ends every session on OzSystems, and on the other sites within a few minutes.</span>
            </div>
            <form method="POST" action="{{ route('logout.everywhere') }}">
                @csrf
                <button type="submit" class="btn btn-danger btn-sm">Sign out everywhere</button>
            </form>
        </div>
    </section>
@endsection
