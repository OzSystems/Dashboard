@extends('layouts.app')

@section('title', 'Wrapped')

@section('content')
    <section class="hero">
        <div>
            <span class="eyebrow">OzSystems Wrapped</span>
            <h1>Wrapped is <span class="accent">coming in 2027.</span></h1>
            <p>Wrapped stats are unavailable in 2026. Your year in review will be available in 2027 across the suite of OzSystems projects.</p>

            <div class="hero-actions">
                <a href="{{ route('home') }}" class="btn btn-ghost">Back to OzSystems</a>
            </div>
        </div>
        <div class="hero-mark" aria-hidden="true">
            <img src="{{ asset('img/brand/ozsystems-mark-on-dark.svg') }}" alt="">
        </div>
    </section>

    <div class="section-title">
        <h2>Coming to every project</h2>
    </div>

    <section class="projects" aria-label="Projects">
        @foreach ($projects as $project)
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
                        <h2>{{ $project['name'] }} Wrapped</h2>
                        <span class="project-tagline">{{ $project['tagline'] }}</span>
                    </div>
                </div>

                <span class="badge badge-muted">Available in 2027</span>
            </article>
        @endforeach
    </section>
@endsection
