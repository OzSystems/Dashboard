<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') · @endif{{ config('app.name', 'OzSystems') }}</title>

    <meta name="description" content="One account for OzBays, OzServer and OzPAX.">
    <meta name="theme-color" content="#060A13">
    <meta property="og:title" content="{{ config('app.name', 'OzSystems') }}">
    <meta property="og:description" content="One account for OzBays, OzServer and OzPAX.">
    <meta property="og:image" content="{{ asset('img/brand/social.png') }}">
    <meta name="twitter:card" content="summary_large_image">

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/site.css') }}?v={{ @filemtime(public_path('css/site.css')) }}">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a class="brand" href="{{ route('home') }}">
                <img src="{{ asset('img/brand/ozsystems-logo-on-dark.png') }}" alt="OzSystems" width="170" height="30">
            </a>

            <nav class="nav" aria-label="Main">
                <a href="{{ route('home') }}" class="hide-sm {{ request()->routeIs('home') ? 'active' : '' }}">Home</a>

                @auth
                    <a href="{{ route('profile.show') }}" class="{{ request()->routeIs('profile.*') ? 'active' : '' }}">Profile</a>
                    @can('view users')
                        <a href="{{ route('admin.users.index') }}" class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}">Users</a>
                    @endcan
                    @can('send emails')
                        <a href="{{ route('admin.emails.index') }}" class="{{ request()->routeIs('admin.emails.*') ? 'active' : '' }}">Emails</a>
                    @endcan
                    @can('manage sites')
                        <a href="{{ route('admin.sites.index') }}" class="{{ request()->routeIs('admin.sites.*') ? 'active' : '' }}">Sites</a>
                    @endcan
                    @can('manage roles')
                        <a href="{{ route('admin.roles.index') }}" class="{{ request()->routeIs('admin.roles.*') ? 'active' : '' }}">Roles</a>
                    @endcan
                    <div class="nav-user">
                        @if (auth()->user()->discordAvatarUrl())
                            <img class="avatar" src="{{ auth()->user()->discordAvatarUrl() }}" alt="">
                        @else
                            <span class="avatar" aria-hidden="true">{{ auth()->user()->initials() }}</span>
                        @endif
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="link">Sign out</button>
                        </form>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="btn btn-primary btn-sm" style="color: var(--ink); margin-left: .5rem;">Sign in</a>
                @endauth
            </nav>
        </div>
    </header>

    <main>
        <div class="container @yield('container-class')">
            @foreach (['success', 'error'] as $type)
                @if (session($type))
                    <div class="flash flash-{{ $type }}" role="{{ $type === 'error' ? 'alert' : 'status' }}">{{ session($type) }}</div>
                @endif
            @endforeach

            @yield('content')
        </div>
    </main>

    <footer class="site-footer">
        <div class="container">
            <span class="footer-brand">
                <img src="{{ asset('img/brand/ozsystems-mark-on-dark.svg') }}" alt="">
                &copy; {{ date('Y') }} OzSystems
            </span>
            <span><a href="{{ route('privacy.policy') }}">Privacy Policy</a> &middot; Not affiliated with or endorsed by VATSIM.</span>
        </div>
    </footer>
</body>
</html>
