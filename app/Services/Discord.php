<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Discord OAuth2 (user) and bot calls used for signing in, linking accounts and joining the server.
 */
class Discord
{
    public const AUTHORIZED = 'authorized';

    public const REVOKED = 'revoked';

    public const UNKNOWN = 'unknown';

    public function authorizeUrl(string $redirectUri, string $scope, string $state): string
    {
        return 'https://discord.com/oauth2/authorize?'.http_build_query([
            'client_id' => config('discord.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $scope,
            'state' => $state,
            'prompt' => 'none',
        ]);
    }

    /**
     * Swap an authorization code for the member's Discord sign-in: access_token, refresh_token and expires_in.
     *
     * @return array{access_token: string, refresh_token?: string, expires_in?: int}
     *
     * @throws RuntimeException
     */
    public function tokens(string $code, string $redirectUri): array
    {
        try {
            $tokens = Http::asForm()->acceptJson()->post(config('discord.api').'/oauth2/token', [
                'client_id' => config('discord.client_id'),
                'client_secret' => config('discord.client_secret'),
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
            ])->throw()->json();
        } catch (RequestException $e) {
            throw new RuntimeException('Discord could not verify your account. Please try again.', previous: $e);
        }

        if (empty($tokens['access_token'])) {
            throw new RuntimeException('Discord could not verify your account. Please try again.');
        }

        return $tokens;
    }

    /**
     * Whether a member's kept Discord sign-in still works: AUTHORIZED, REVOKED (they took OzSystems off their
     * Authorised Apps) or UNKNOWN (Discord could not say; leave them as they are). A sign-in about to run out is
     * renewed, and the new one saved.
     */
    public function checkAuthorization(User $user): string
    {
        if (! $user->hasStoredDiscordAuthorization()) {
            return self::UNKNOWN;
        }

        try {
            if ($user->discord_token_expires_at?->isAfter(now()->addDay())) {
                $response = Http::acceptJson()->withToken((string) $user->discord_access_token)->get(config('discord.api').'/oauth2/@me');

                if ($response->successful()) {
                    return (string) $response->json('user.id') === (string) $user->discord_user_id ? self::AUTHORIZED : self::UNKNOWN;
                }
                if ($response->status() !== 401) {
                    return self::UNKNOWN;
                }
                // Refused: renewing settles whether it was taken away or has just run out early
            }

            $response = Http::asForm()->acceptJson()->post(config('discord.api').'/oauth2/token', [
                'client_id' => config('discord.client_id'),
                'client_secret' => config('discord.client_secret'),
                'grant_type' => 'refresh_token',
                'refresh_token' => $user->discord_refresh_token,
            ]);
        } catch (Throwable) {
            return self::UNKNOWN;
        }

        if ($response->successful() && $response->json('access_token')) {
            $user->rememberDiscordAuthorization($response->json());
            $user->save();

            return self::AUTHORIZED;
        }

        if ($response->status() !== 400 || $response->json('error') !== 'invalid_grant') {
            return self::UNKNOWN;
        }

        // They may have relinked since this account was loaded: then only the old sign-in is dead, not the link
        return $user->fresh()?->discord_refresh_token === $user->discord_refresh_token ? self::REVOKED : self::UNKNOWN;
    }

    /**
     * The Discord user an access token belongs to: ['id' => ..., 'username' => ..., 'avatar' => ...].
     *
     * @throws RuntimeException
     */
    public function user(string $accessToken): array
    {
        try {
            return Http::acceptJson()->withToken($accessToken)->get(config('discord.api').'/users/@me')->throw()->json();
        } catch (RequestException $e) {
            throw new RuntimeException('Could not load your Discord profile. Please try again.', previous: $e);
        }
    }

    public static function avatarUrl(array $discordUser): ?string
    {
        return empty($discordUser['avatar'])
            ? null
            : 'https://cdn.discordapp.com/avatars/'.$discordUser['id'].'/'.$discordUser['avatar'].'.png';
    }

    /**
     * Add the member to the guild (needs the guilds.join scope on $accessToken) with their nickname and member role.
     * Discord changes nothing for someone already in it.
     *
     * @return bool whether they were added; false if they were already in the server
     *
     * @throws RuntimeException
     */
    public function addGuildMember(string $discordUserId, string $accessToken, string $nickname): bool
    {
        try {
            return $this->bot()->put($this->guildMemberUrl($discordUserId), array_filter([
                'access_token' => $accessToken,
                'nick' => mb_substr($nickname, 0, 32),
                'roles' => array_values(array_filter([config('discord.member_role')])),
            ]))->throw()->status() !== 204;
        } catch (RequestException $e) {
            throw new RuntimeException('Could not add you to the Discord server. Please try again.', previous: $e);
        }
    }

    /**
     * Remove the member from the guild. A member who has already left is not an error.
     *
     * @throws RuntimeException
     */
    public function removeGuildMember(string $discordUserId): void
    {
        $response = $this->bot()->delete($this->guildMemberUrl($discordUserId));

        if ($response->failed() && $response->status() !== 404) {
            throw new RuntimeException('Could not remove you from the Discord server. Please try again.');
        }
    }

    /**
     * Everyone in the guild, fetched 1000 at a time.
     *
     * @return array<int, array<string, mixed>>
     */
    public function guildMembers(): array
    {
        $members = [];
        $after = '0';

        do {
            $page = $this->bot()->get(config('discord.api').'/guilds/'.config('discord.guild_id').'/members', [
                'limit' => 1000,
                'after' => $after,
            ])->throw()->json();

            $members = array_merge($members, $page);
            $after = $page === [] ? $after : end($page)['user']['id'];
        } while (count($page) === 1000);

        return $members;
    }

    /** @return array<string, mixed>|null null when they are not in the server */
    public function guildMember(string $discordUserId): ?array
    {
        $response = $this->bot()->get($this->guildMemberUrl($discordUserId));

        return $response->status() === 404 ? null : $response->throw()->json();
    }

    /** Refused by Discord for anyone whose highest role is above the bot's, and for the server owner. */
    public function setNickname(string $discordUserId, string $nickname): void
    {
        $this->bot()->patch($this->guildMemberUrl($discordUserId), ['nick' => $nickname])->throw();
    }

    /** Adds one role to a member, leaving their other roles as they are. */
    public function addGuildMemberRole(string $discordUserId, string $roleId): void
    {
        $this->bot()->put($this->guildMemberUrl($discordUserId).'/roles/'.$roleId)->throw();
    }

    /** Takes one role off a member, leaving their other roles as they are. */
    public function removeGuildMemberRole(string $discordUserId, string $roleId): void
    {
        $this->bot()->delete($this->guildMemberUrl($discordUserId).'/roles/'.$roleId)->throw();
    }

    /** @param array<int, string> $pinging Discord users the message may ping; nobody else is, whatever it says */
    public function sendMessage(string $channelId, string $message, array $pinging = []): void
    {
        $this->bot()->post(config('discord.api').'/channels/'.$channelId.'/messages', [
            'content' => $message,
            'allowed_mentions' => ['parse' => [], 'users' => array_values($pinging)],
        ])->throw();
    }

    /** A direct message from the bot: Discord opens (or finds) the DM channel with the user, then it is posted there. */
    public function sendDirectMessage(string $discordUserId, string $message): void
    {
        $channel = $this->bot()->post(config('discord.api').'/users/@me/channels', ['recipient_id' => $discordUserId])->throw()->json('id');
        $this->sendMessage((string) $channel, $message);
    }

    /** Calls as the bot. When Discord says to slow down, waits as long as it asks (up to 5 seconds) and tries again. */
    private function bot(): PendingRequest
    {
        return Http::acceptJson()
            ->withHeaders(['Authorization' => 'Bot '.config('discord.bot_token')])
            ->retry(
                3,
                fn (int $attempt, Throwable $e) => (int) ceil(min(5, $e instanceof RequestException ? (float) ($e->response->json('retry_after') ?? 1) : 1) * 1000),
                fn (Throwable $e) => $e instanceof RequestException && $e->response->status() === 429,
                throw: false,
            );
    }

    private function guildMemberUrl(string $discordUserId): string
    {
        return config('discord.api').'/guilds/'.config('discord.guild_id').'/members/'.$discordUserId;
    }
}
