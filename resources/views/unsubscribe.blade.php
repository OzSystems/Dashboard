@extends('layouts.app')

@section('title', 'Email preferences')

@section('content')
    <div class="auth-card">
        @if ($done)
            <h1>You are unsubscribed</h1>
            <p>You will no longer receive OzSystems announcements. You can turn them back on in your profile.</p>
        @else
            <h1>Unsubscribe?</h1>
            <p>You will no longer receive OzSystems announcements.</p>
            <form method="POST" action="{{ url()->full() }}">
                <button type="submit" class="btn btn-primary btn-block">Unsubscribe</button>
            </form>
        @endif
    </div>
@endsection
