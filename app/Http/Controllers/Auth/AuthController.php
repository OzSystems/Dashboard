<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Discord;
use App\Services\DiscordRoleSync;
use App\Services\VatsimConnect;
use App\Services\VatsimMembers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function connectLogin(Request $request, VatsimConnect $connect): RedirectResponse
    {
        $request->session()->put('oauth_state.connect', $state = Str::random(40));

        return redirect()->away($connect->authorizeUrl($state));
    }

    public function validateConnectLogin(Request $request, VatsimConnect $connect): RedirectResponse
    {
        if (! $this->stateMatches($request, 'connect') || ! $request->filled('code')) {
            return redirect()->route('login')->with('error', 'Sign in was cancelled or has expired. Please try again.');
        }

        try {
            $data = $connect->userFromCode($request->string('code'));
        } catch (RuntimeException $e) {
            report($e->getPrevious() ?? $e);

            return redirect()->route('login')->with('error', $e->getMessage());
        }

        $user = User::updateOrCreate(
            ['id' => $data->cid],
            [
                'email' => $data->personal->email ?? null,
                'fname' => $data->personal->name_first ?? (string) $data->cid,
                'lname' => $data->personal->name_last ?? (string) $data->cid,
            ]
        );

        // A new member's ratings, once the page has been sent, rather than at the next daily update
        if ($user->fresh()->vatsim_checked_at === null) {
            defer(fn () => $this->fetchRatings($user->id));
        }

        return $this->signIn($request, $user);
    }

    /** Sign in with Discord - only for members who have already linked Discord to their account. */
    public function discordLogin(Request $request, Discord $discord): RedirectResponse
    {
        $request->session()->put('oauth_state.discord_login', $state = Str::random(40));

        return redirect()->away($discord->authorizeUrl(route('auth.discord.callback'), 'identify', $state));
    }

    public function discordCallback(Request $request, Discord $discord): RedirectResponse
    {
        if (! $this->stateMatches($request, 'discord_login') || ! $request->filled('code')) {
            return redirect()->route('login')->with('error', 'Sign in was cancelled or has expired. Please try again.');
        }

        try {
            $tokens = $discord->tokens($request->string('code'), route('auth.discord.callback'));
            $discordUser = $discord->user($tokens['access_token']);
        } catch (RuntimeException $e) {
            report($e->getPrevious() ?? $e);

            return redirect()->route('login')->with('error', $e->getMessage());
        }

        $user = User::where('discord_user_id', $discordUser['id'])->first();

        if ($user === null) {
            return redirect()->route('login')->with('error', 'That Discord account is not linked to an OzSystems account yet. Sign in with VATSIM first, then link Discord from your profile.');
        }

        // Kept, so the role sync can tell if they later take OzSystems off their Discord account
        $user->rememberDiscordAuthorization($tokens);
        $user->fill([
            'discord_username' => $discordUser['username'],
            'discord_avatar' => Discord::avatarUrl($discordUser),
        ])->save();

        return $this->signIn($request, $user);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'You have been signed out.');
    }

    /** Ends every session, here and (at their next sync) on every site. */
    public function logoutEverywhere(Request $request): RedirectResponse
    {
        $request->user()->forceFill([
            'sessions_valid_from' => now(),
            'remember_token' => Str::random(60),
        ])->save();

        return $this->logout($request)->with('success', 'You have been signed out everywhere. Other sites follow within a few minutes.');
    }

    private function fetchRatings(int $cid): void
    {
        $vatsim = app(VatsimMembers::class);

        try {
            $vatsim->save($cid, $vatsim->find($cid));
        } catch (RuntimeException $e) {
            Log::warning("Could not get {$cid}'s ratings at sign in: {$e->getMessage()}"); // the daily update will

            return;
        }

        app(DiscordRoleSync::class)->syncMemberSoon(User::find($cid));
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
        if (! $user->isActive()) {
            return redirect()->route('login')->with('error', 'Your account has been suspended.');
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('profile.show'))->with('success', "Welcome back, {$user->fullName('F')}!");
    }

    /** The OAuth state we sent must come back unchanged, or the callback did not come from a sign in we started. */
    private function stateMatches(Request $request, string $flow): bool
    {
        $expected = $request->session()->pull("oauth_state.{$flow}");

        return is_string($expected) && hash_equals($expected, (string) $request->query('state'));
    }
}
