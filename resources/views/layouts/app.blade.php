<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') · @endif{{ config('app.name', 'OzSystems') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/site.css') }}?v={{ @filemtime(public_path('css/site.css')) }}">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a class="brand" href="{{ route('home') }}">
                <span class="brand-mark" aria-hidden="true">Oz</span>
                OzSystems
            </a>

            <nav class="nav" aria-label="Main">
                <a href="{{ route('home') }}" class="hide-sm {{ request()->routeIs('home') ? 'active' : '' }}">Home</a>

                @auth
                    <a href="{{ route('profile.show') }}" class="{{ request()->routeIs('profile.*') ? 'active' : '' }}">Profile</a>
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
                    <a href="{{ route('login') }}" class="btn btn-primary btn-sm" style="color:#fff; margin-left:.5rem;">Sign in</a>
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
            <span>&copy; {{ date('Y') }} OzSystems. One account for OzBays, OzServer and OzPAX.</span>
            <span>Not affiliated with or endorsed by VATSIM.</span>
        </div>
    </footer>
</body>
</html>
