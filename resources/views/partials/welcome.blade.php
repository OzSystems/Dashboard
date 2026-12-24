{{-- Shown on OzSystems' own pages until the member clicks "I understand". Closing it only hides it for this visit
     (public/js/welcome.js). Signing in to another site never loads a page here, so does not show it. --}}
<dialog class="welcome" id="welcome" aria-labelledby="welcome-title" data-member="{{ $user->id }}">
    <div class="welcome-head">
        <img src="{{ asset('img/brand/ozsystems-mark-on-dark.svg') }}" alt="">
        <h2 id="welcome-title">Welcome to OzSystems, {{ $user->fullName('F') }}!</h2>
        <button type="button" class="welcome-close" data-welcome-close aria-label="Close for now">&times;</button>
    </div>

    <div class="welcome-body">
        <p>This is your one account for OzBays, OzServer and OzPAX.</p>

        @if ($user->discord_member)
            <h3>Get involved on Discord</h3>
            <p>You are already in our server, so come and say hello! Join the conversation, report a bug with <strong>/bug</strong>, or suggest an idea with <strong>/feature</strong>. Your feedback helps shape the projects.</p>
        @else
            <h3>Join our Discord</h3>
            <p>Discord is the place to stay up to date and get involved in the projects: news, feature requests, bug reports and help.</p>
            <p><a href="{{ route('profile.discord.join') }}" class="btn btn-discord btn-sm" data-welcome-close>Join the Discord server</a></p>
        @endif

        <h3>Choose your notifications</h3>
        <p>Pick what you are pinged about under <a href="{{ route('profile.show') }}#news" data-welcome-close>Discord announcements</a> on your profile. You can change it at any time.</p>
    </div>

    <form class="welcome-foot" method="POST" action="{{ route('welcome.understood') }}">
        @csrf
        <button type="submit" class="btn btn-primary">I understand</button>
    </form>
</dialog>
<script src="{{ asset('js/welcome.js') }}?v={{ @filemtime(public_path('js/welcome.js')) }}"></script>
