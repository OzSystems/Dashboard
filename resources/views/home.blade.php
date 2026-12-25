@extends('layouts.app')

@section('content')
    <section class="hero">
        <div>
            <span class="eyebrow">Welcome to OzSystems</span>
            <h1>Bringing your simulation <span class="accent">to life.</span></h1>
            <p>Live bays, connected controllers and passengers with somewhere to be. OzSystems is the home of projects that make flying and controlling on VATSIM feel more real.</p>

            <div class="hero-actions">
                @auth
                    <a href="{{ route('profile.show') }}" class="btn btn-primary">Manage your profile</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-primary">Sign in with VATSIM</a>
                @endauth
                <a href="#projects" class="btn btn-ghost">Explore the projects</a>
            </div>
            <p class="hero-note">One VATSIM sign-in for every project.</p>
        </div>
        <div class="hero-mark" aria-hidden="true">
            <img src="{{ asset('img/brand/ozsystems-mark-on-dark.svg') }}" alt="">
        </div>
    </section>

    <div class="section-title" id="projects">
        <h2>OzSystem Projects</h2>
    </div>

    <section class="projects" aria-label="Projects">
        @foreach ($projects as $key => $project)
            <article class="project-card" style="--accent: {{ $project['accent'] }}">
                <div class="project-head">
                    <div class="project-logo">
                        @if ($project['logo'])
                            <img src="{{ asset($project['logo']) }}" alt="">
                        @else
                            <span aria-hidden="true">{{ mb_substr($project['name'], 2, 1) }}</span>
                        @endif
                    </div>
                    <div>
                        <h2>{{ $project['name'] }}</h2>
                        <span class="project-tagline">{{ $project['tagline'] }}</span>
                    </div>
                </div>

                <p>{{ $project['description'] }}</p>

                @if ($project['url'])
                    <a href="{{ $project['url'] }}" class="btn btn-ghost btn-sm" target="_blank" rel="noopener">Open {{ $project['name'] }} &rarr;</a>
                @else
                    <span class="badge badge-muted">Coming soon</span>
                @endif
            </article>
        @endforeach
    </section>

    <section class="features" aria-label="How it works">
        <div class="feature">
            <span class="num">01</span>
            <h3>Sign in with VATSIM</h3>
            <p>Your account is your VATSIM CID. Your name and email are kept up to date from VATSIM every time you sign in.</p>
        </div>
        <div class="feature">
            <span class="num">02</span>
            <h3>Link Discord once</h3>
            <p>Connect Discord here and it carries over to every project, including server roles and notifications.</p>
        </div>
        <div class="feature">
            <span class="num">03</span>
            <h3>Roles managed centrally</h3>
            <p>Roles and permissions live in OzSystems, so access to each project is granted from one place.</p>
        </div>
    </section>
@endsection
