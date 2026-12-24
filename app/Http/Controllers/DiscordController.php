<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Discord;
use App\Services\DiscordRoleSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Linking a Discord account to the signed-in member, refreshing the link, joining the Discord server, and unlinking.
 * They share one callback; the session remembers which one was started. Each keeps the member's Discord sign-in, so
 * the role sync can tell if they later take OzSystems off their Discord account, and updates them in the server at once.
 */
class DiscordController extends Controller
{
    private const INTENTS = [
        'link' => 'identify',
        'refresh' => 'identify',
        'join' => 'identify guilds.join',
    ];

    public function link(Request $request, Discord $discord): RedirectResponse
    {
        return $this->redirectToDiscord($request, $discord, 'link');
    }

    /**
     * Where the bot's /relink sends people: Discord's approval again (skipped by Discord for anyone who has approved
     * before), which keeps their sign-in and brings their server roles up to date. Links Discord for anyone who has
     * not yet.
     */
    public function refresh(Request $request, Discord $discord): RedirectResponse
    {
        return $this->redirectToDiscord($request, $discord, 'refresh');
    }

    public function join(Request $request, Discord $discord): RedirectResponse
    {
        return $this->redirectToDiscord($request, $discord, 'join');
    }

    public function callback(Request $request, Discord $discord, DiscordRoleSync $sync): RedirectResponse
    {
        $started = $request->session()->pull('discord_oauth');
        $intent = $started['intent'] ?? null;

        if (! isset(self::INTENTS[$intent]) || ! hash_equals((string) $started['state'], (string) $request->query('state')) || ! $request->filled('code')) {
            return $this->back('error', 'Discord linking was cancelled or has expired. Please try again.');
        }

        try {
            $tokens = $discord->tokens($request->string('code'), route('profile.discord.callback'));
            $accessToken = $tokens['access_token'];
            $discordUser = $discord->user($accessToken);
        } catch (RuntimeException $e) {
            report($e->getPrevious() ?? $e);

            return $this->back('error', $e->getMessage());
        }

        $user = $request->user();

        $linkedElsewhere = User::where('discord_user_id', $discordUser['id'])->whereKeyNot($user->getKey())->exists();
        if ($linkedElsewhere) {
            return $this->back('error', 'This Discord account has already been linked by another member.');
        }

        $refreshed = $user->discord_user_id === (string) $discordUser['id'];

        $user->fill([
            'discord_user_id' => $discordUser['id'],
            'discord_username' => $discordUser['username'],
            'discord_avatar' => Discord::avatarUrl($discordUser),
        ]);
        $user->rememberDiscordAuthorization($tokens);

        $user->save();

        if ($intent === 'join') {
            try {
                $added = $discord->addGuildMember($discordUser['id'], $accessToken, $user->fullName('FLC'));
            } catch (RuntimeException $e) {
                report($e->getPrevious() ?? $e);

                return $this->back('error', $e->getMessage());
            }

            $user->discord_member = true;
            $user->save();
            $sync->syncMember($user);

            return $this->back('success', $added ? 'You have joined the Discord server!' : 'You are already in the Discord server.');
        }

        $done = $refreshed ? 'Discord connection refreshed.' : "Linked with Discord account {$discordUser['username']}!";

        return $this->back('success', $done.' '.match ($sync->syncMember($user)) {
            DiscordRoleSync::UPDATED => 'Your server roles are up to date.',
            DiscordRoleSync::NOT_IN_SERVER => 'You can now join our Discord server.',
            default => 'Your server roles will follow within 10 minutes.',
        });
    }

    public function unlink(Request $request, Discord $discord): RedirectResponse
    {
        $user = $request->user();

        if ($user->discord_member && $user->discord_user_id) {
            try {
                $discord->removeGuildMember($user->discord_user_id);
            } catch (RuntimeException $e) {
                return $this->back('error', $e->getMessage());
            }
        }

        $user->forgetDiscord();
        $user->save();

        return $this->back('success', 'Discord account unlinked.');
    }

    private function redirectToDiscord(Request $request, Discord $discord, string $intent): RedirectResponse
    {
        $request->session()->put('discord_oauth', ['intent' => $intent, 'state' => $state = Str::random(40)]);

        return redirect()->away($discord->authorizeUrl(route('profile.discord.callback'), self::INTENTS[$intent], $state));
    }

    private function back(string $type, string $message): RedirectResponse
    {
        return redirect()->to(route('profile.show').'#discord')->with($type, $message);
    }
}
