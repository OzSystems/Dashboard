@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
    <div class="auth-card">
        <img class="auth-mark" src="{{ asset('img/brand/ozsystems-mark-on-dark.svg') }}" alt="">
        <h1>Sign in to OzSystems</h1>
        <p>Use your VATSIM account to access all OzSystems projects. One account, everywhere.</p>

        <a href="{{ route('auth.connect.login') }}" class="btn btn-primary btn-block">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/></svg>
            Sign in with VATSIM
        </a>
        <p class="hint">By signing in, you agree to our <a href="{{ route('privacy.policy') }}">Privacy Policy</a>.</p>
    </div>
@endsection
