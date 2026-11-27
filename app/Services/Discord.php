<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Discord OAuth2 (user) and bot calls used for signing in, linking accounts and joining the server.
 */
class Discord
{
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
     * Swap an authorization code for an access token.
     *
     * @throws RuntimeException
     */
    public function accessToken(string $code, string $redirectUri): string
    {
        try {
            return (string) Http::asForm()->post(config('discord.api').'/oauth2/token', [
                'client_id' => config('discord.client_id'),
                'client_secret' => config('discord.client_secret'),
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
            ])->throw()->json('access_token');
        } catch (RequestException $e) {
            throw new RuntimeException('Discord could not verify your account. Please try again.', previous: $e);
        }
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
     *
     * @throws RuntimeException
     */
    public function addGuildMember(string $discordUserId, string $accessToken, string $nickname): void
    {
        try {
            $this->bot()->put($this->guildMemberUrl($discordUserId), array_filter([
                'access_token' => $accessToken,
                'nick' => mb_substr($nickname, 0, 32),
                'roles' => array_values(array_filter([config('discord.member_role')])),
            ]))->throw();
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

    private function bot()
    {
        return Http::acceptJson()->withHeaders(['Authorization' => 'Bot '.config('discord.bot_token')]);
    }

    private function guildMemberUrl(string $discordUserId): string
    {
        return config('discord.api').'/guilds/'.config('discord.guild_id').'/members/'.$discordUserId;
    }
}
