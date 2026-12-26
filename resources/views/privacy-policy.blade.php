@extends('layouts.app')

@section('title', 'Privacy Policy')
@section('container-class', 'container-narrow')

{{--
    To change this policy: edit the text, then add a version to the top of this list. The version and date, the "What
    changed" box and the "Updated" tags all come from it. Put {!! $changedIn('1.2') !!} inside the tag of each new or
    reworded line, with the new version: it is highlighted until the next version.
--}}
@php
    $versions = [
        [
            'version' => '1.2',
            'date' => '26 December 2026',
            // Section number => what changed in it
            'changes' => [
                3 => 'Email is now the main way to contact us. Discord is the second.',
                4 => 'We now store your VATSIM ratings, region, division, and the dates you joined VATSIM and last changed rating, and update them every 24 hours. Before this, we did not store them.',
                5 => 'We use them to show your VATSIM details on your profile, and to give you roles for your ratings in our Discord server if you have linked Discord.',
                7 => 'Other people can see your rating roles in our Discord server. We send VATSIM your CID to look up your details.',
                10 => 'Your VATSIM ratings are tied to your VATSIM account, so we cannot change or remove them while you have an account here.',
            ],
        ],
        [
            'version' => '1.1',
            'date' => '8 December 2026',
            'changes' => [
                4 => 'We no longer record which of our emails were sent to you.',
                5 => 'Announcement emails start turned on for new accounts. You can turn them off at any time on your profile.',
            ],
        ],
        ['version' => '1.0', 'date' => '1 December 2026', 'changes' => [1 => 'First version. It replaced the OzBays Privacy Policy.']],
    ];
    $current = $versions[0];
    $changedIn = fn (string $version) => $version === $current['version'] ? 'class="changed"' : '';
    $updated = fn (int $section) => isset($current['changes'][$section]) ? '<span class="badge badge-success">Updated</span>' : '';
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Privacy Policy</h1>
            <p>Version {{ $current['version'] }}. Last updated {{ $current['date'] }}.</p>
        </div>
    </div>

    <section class="card">
        <div class="card-body prose">
            <h2>What changed in version {{ $current['version'] }}</h2>
            <ul>
                @foreach ($current['changes'] as $section => $change)
                    <li><a href="#section-{{ $section }}">Section {{ $section }}</a>: {{ $change }}</li>
                @endforeach
            </ul>
            <p>These sections are tagged "Updated" below, with the new wording highlighted.</p>

            <details>
                <summary>Earlier versions</summary>
                @foreach (array_slice($versions, 1) as $earlier)
                    <h3>Version {{ $earlier['version'] }}, {{ $earlier['date'] }}</h3>
                    <ul>
                        @foreach ($earlier['changes'] as $section => $change)
                            <li>Section {{ $section }}: {{ $change }}</li>
                        @endforeach
                    </ul>
                @endforeach
            </details>
        </div>
    </section>

    <article class="card">
        <div class="card-body prose">
            <h2 id="section-1">1. Purpose {!! $updated(1) !!}</h2>
            <p>OzSystems is the sign-in and account system for OzBays, OzServer and OzPAX (the "connected sites"). You have one account, stored and managed here, and connected sites use a limited, temporary copy of it. This policy explains what we collect, why, who can see it, and how to have it removed. It replaces the OzBays Privacy Policy.</p>

            <h2 id="section-2">2. Changes to this policy {!! $updated(2) !!}</h2>
            <p>Changes are announced in our Discord server, which you can join from your profile after signing in. The top of this page shows the current version, what changed in it, and what changed in earlier versions.</p>

            <h2 id="section-3">3. Contact {!! $updated(3) !!}</h2>
            <p {!! $changedIn('1.2') !!}>Questions and requests about your data go to the Lead Developer, Joshua Micallef, by email to <a href="mailto:joshua@ozsystems.org">joshua@ozsystems.org</a>. If you cannot use email, send a Discord direct message to <strong>@joshuam02</strong>. Please include "OzSystems Privacy Policy" in the subject or message so that it is answered promptly.</p>

            <h2 id="section-4">4. What we collect {!! $updated(4) !!}</h2>
            <h3>From VATSIM, when you sign in</h3>
            <ul>
                <li>VATSIM Certificate Number (CID)</li>
                <li>Full name</li>
                <li>Email address, if you share it</li>
            </ul>
            <p>Your name and email are refreshed each time you sign in with VATSIM.</p>

            <h3>From VATSIM's public member records</h3>
            <ul {!! $changedIn('1.2') !!}>
                <li>Your controller (ATC), pilot and military ratings, and when your rating last changed</li>
                <li>Your region, division and subdivision</li>
                <li>When you joined VATSIM</li>
            </ul>
            <p {!! $changedIn('1.2') !!}>VATSIM is polled every 24 hours to keep this data current.</p>

            <h3>From Discord, only if you link it</h3>
            <ul>
                <li>Discord user ID and username</li>
                <li>Discord profile picture</li>
                <li>Whether you joined our Discord server through your profile</li>
            </ul>

            <h3>From using your account</h3>
            <ul>
                <li>Your display name choice, email and notification preferences, and settings for connected sites</li>
                <li>Your roles, the access they give you, and whether your account is suspended</li>
                <li>When your account was made, when you last signed in or used OzSystems, and when you first and last signed in to each connected site</li>
                <li>Your IP address and browser type, with your sign-in session</li>
                <li>Log entries for sign-ins to connected sites, and for changes staff make to accounts</li>
            </ul>
            <p>We never see or store your VATSIM or Discord password.</p>

            <h2 id="section-5">5. How we use it {!! $updated(5) !!}</h2>
            <ul>
                <li>To sign you in here and on the connected sites, and keep you signed in</li>
                <li>To show your name in the format you have chosen</li>
                <li>To decide what you can do on each site, from your roles</li>
                <li>To apply your settings on connected sites</li>
                <li {!! $changedIn('1.2') !!}>To show your VATSIM details on your profile</li>
                <li {!! $changedIn('1.2') !!}>To set your nickname and roles in our Discord server, including roles for your VATSIM ratings, if you have linked Discord</li>
                <li>To email you announcements, which start turned on and can be turned off at any time on your profile, and essential notices about your account or our services</li>
                <li>To keep accounts secure, including suspending them and signing them out everywhere</li>
            </ul>

            <h2 id="section-6">6. What connected sites receive {!! $updated(6) !!}</h2>
            <p>Connected sites are run by us. Each one receives only:</p>
            <ul>
                <li>Your CID, and your name as you have chosen to show it</li>
                <li>Your Discord profile picture, if you have linked Discord</li>
                <li>Your roles, and your access on that site</li>
                <li>Your settings for that site</li>
                <li>Whether your account is active, and whether you have signed out everywhere</li>
            </ul>
            <p>They do not receive your email address, or your full name unless you have chosen to show it. The copy is sent directly between our servers, replaced about every five minutes, kept encrypted, and expires within 24 hours if it is not replaced. Connected sites do not store accounts; their own records refer to you only by your CID, apart from anything you write in them.</p>
            <p>OzBays receives every account, as it shows staff and sends notifications to members. Other connected sites receive only the accounts of people who have signed in to them.</p>

            <h3>What connected sites do with it</h3>
            <p>Connected sites match your CID to your activity on the VATSIM network, which is public, to provide their features. For example, OzBays shows your flight with its assigned bay, keeps your flight history and bay requests, and messages you over the Hoppie network unless you turn that off. Anything you submit to a connected site, such as feedback, is kept by that site.</p>

            <h2 id="section-7">7. Who can see it {!! $updated(7) !!}</h2>
            <ul>
                <li><strong>Other people</strong> may see your name in your chosen format, your roles and your profile picture on connected sites and in our Discord server. You can show only your CID.</li>
                <li {!! $changedIn('1.2') !!}><strong>Members of our Discord server</strong> can see the roles for your VATSIM ratings, if you have linked Discord.</li>
                <li><strong>Staff</strong> given access to user records can see your CID, name, roles, Discord username, account status, and when you joined and were last seen. Access is limited by role.</li>
                <li><strong>The Lead Developers</strong> who run our servers can access all stored data, for maintenance and to answer requests.</li>
            </ul>
            <p>We do not sell your data, or share it with anyone else, except as needed for these services to work:</p>
            <ul>
                <li {!! $changedIn('1.2') !!}><strong>VATSIM</strong> signs you in, and receives your CID when we look up your VATSIM details.</li>
                <li {!! $changedIn('1.2') !!}><strong>Discord</strong> receives your nickname and roles for our server, including your rating roles, if you have linked it. Your browser also loads Discord profile pictures from Discord.</li>
                <li><strong>Google Fonts</strong> provides this site's lettering, so your browser sends Google your IP address.</li>
            </ul>

            <h2 id="section-8">8. Cookies {!! $updated(8) !!}</h2>
            <p>We use only the cookies needed to sign you in, keep you signed in, and protect forms. Connected sites set their own, and may use one to count visits.</p>

            <h2 id="section-9">9. How long we keep it {!! $updated(9) !!}</h2>
            <p>We keep your account until you ask us to remove it. Sign-in sessions and the one-time codes used to sign in to connected sites expire, and are cleared out over time. A suspension may be kept for as long as it applies.</p>

            <h2 id="section-10">10. Your choices {!! $updated(10) !!}</h2>
            <ul>
                <li>Change your name format, settings and email preferences at any time on your profile.</li>
                <li>Unlink Discord on your profile, which removes the Discord details we hold. If you joined our server through your profile, it also removes you from it.</li>
                <li>Sign out everywhere, from your profile.</li>
                <li {!! $changedIn('1.2') !!}>Ask for a copy of your data, or for it to be corrected, using the contact in section 3. Your name, email and VATSIM details come from VATSIM, so correct those there.</li>
                <li {!! $changedIn('1.2') !!}>Your VATSIM ratings, and the roles that show them, are always tied to your VATSIM account. We cannot change or remove them while you have an account here.</li>
            </ul>

            <h2 id="section-11">11. Agreement and removal {!! $updated(11) !!}</h2>
            <p>By signing in, you agree to this policy and to your data being used as it describes. If you no longer agree, ask us to remove your account using the contact in section 3. We will erase your personal data and preferences from OzSystems and the connected sites, and you will no longer be able to use features that need an account.</p>

            <p class="hint">OzSystems is not affiliated with or endorsed by VATSIM. VATSIM and Discord have their own privacy policies.</p>
        </div>
    </article>
@endsection
