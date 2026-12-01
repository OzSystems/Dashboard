@extends('layouts.app')

@section('title', 'Privacy Policy')
@section('container-class', 'container-narrow')

@section('content')
    <div class="page-head">
        <div>
            <h1>Privacy Policy</h1>
            <p>Version 1.0. Last updated 1 December 2026.</p>
        </div>
    </div>

    <article class="card">
        <div class="card-body prose">
            <h2>1. Purpose</h2>
            <p>OzSystems is the sign-in and account system for OzBays, OzServer and OzPAX (the "connected sites"). You have one account, stored and managed here, and connected sites use a limited, temporary copy of it. This policy explains what we collect, why, who can see it, and how to have it removed. It replaces the OzBays Privacy Policy.</p>

            <h2>2. Changes to this policy</h2>
            <p>Changes are announced in our Discord server, which you can join from your profile after signing in. The version and date at the top of this page show when it last changed.</p>

            <h2>3. Contact</h2>
            <p>Questions and requests about your data go to the Lead Developer, Joshua Micallef, by Discord direct message to <strong>@joshuam02</strong>. Please include "OzSystems Privacy Policy" in your message so that it is answered promptly.</p>

            <h2>4. What we collect</h2>
            <h3>From VATSIM, when you sign in</h3>
            <ul>
                <li>VATSIM Certificate Number (CID)</li>
                <li>Full name</li>
                <li>Email address, if you share it</li>
            </ul>
            <p>Your name and email are refreshed each time you sign in with VATSIM. VATSIM also sends us your VATSIM details, such as your rating, which we check are present but do not store.</p>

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
                <li>Which of our emails were sent to you</li>
                <li>Log entries for sign-ins to connected sites, and for changes staff make to accounts</li>
            </ul>
            <p>We never see or store your VATSIM or Discord password.</p>

            <h2>5. How we use it</h2>
            <ul>
                <li>To sign you in here and on the connected sites, and keep you signed in</li>
                <li>To show your name in the format you have chosen</li>
                <li>To decide what you can do on each site, from your roles</li>
                <li>To apply your settings on connected sites</li>
                <li>To set your nickname and roles in our Discord server, if you have linked Discord</li>
                <li>To email you announcements if you have turned them on, and essential notices about your account or our services</li>
                <li>To keep accounts secure, including suspending them and signing them out everywhere</li>
            </ul>

            <h2>6. What connected sites receive</h2>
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

            <h2>7. Who can see it</h2>
            <ul>
                <li><strong>Other people</strong> may see your name in your chosen format, your roles and your profile picture on connected sites and in our Discord server. You can show only your CID.</li>
                <li><strong>Staff</strong> given access to user records can see your CID, name, roles, Discord username, account status, and when you joined and were last seen. Access is limited by role.</li>
                <li><strong>The Lead Developers</strong> who run our servers can access all stored data, for maintenance and to answer requests.</li>
            </ul>
            <p>We do not sell your data, or share it with anyone else, except as needed for these services to work:</p>
            <ul>
                <li><strong>VATSIM</strong> signs you in.</li>
                <li><strong>Discord</strong> receives your nickname and roles for our server, if you have linked it. Your browser also loads Discord profile pictures from Discord.</li>
                <li><strong>Google Fonts</strong> provides this site's lettering, so your browser sends Google your IP address.</li>
            </ul>

            <h2>8. Cookies</h2>
            <p>We use only the cookies needed to sign you in, keep you signed in, and protect forms. Connected sites set their own, and may use one to count visits.</p>

            <h2>9. How long we keep it</h2>
            <p>We keep your account until you ask us to remove it. Sign-in sessions and the one-time codes used to sign in to connected sites expire, and are cleared out over time. A suspension may be kept for as long as it applies.</p>

            <h2>10. Your choices</h2>
            <ul>
                <li>Change your name format, settings and email preferences at any time on your profile.</li>
                <li>Unlink Discord on your profile, which removes the Discord details we hold. If you joined our server through your profile, it also removes you from it.</li>
                <li>Sign out everywhere, from your profile.</li>
                <li>Ask for a copy of your data, or for it to be corrected, using the contact in section 3. Your name and email come from VATSIM, so correct those there.</li>
            </ul>

            <h2>11. Agreement and removal</h2>
            <p>By signing in, you agree to this policy and to your data being used as it describes. If you no longer agree, ask us to remove your account using the contact in section 3. We will erase your personal data and preferences from OzSystems and the connected sites, and you will no longer be able to use features that need an account.</p>

            <p class="hint">OzSystems is not affiliated with or endorsed by VATSIM. VATSIM and Discord have their own privacy policies.</p>
        </div>
    </article>
@endsection
