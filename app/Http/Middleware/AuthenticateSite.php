<?php

namespace App\Http\Middleware;

use App\Models\Site;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks a site's access token. 'site' takes the token a site gets for itself; 'user' takes the one it gets for a
 * member signing in. Neither works in place of the other. Sets the site (and account) on the request.
 */
class AuthenticateSite
{
    public function __construct(private ResourceServer $server) {}

    public function handle(Request $request, Closure $next, string $kind): Response
    {
        try {
            $token = AccessToken::fromPsrRequest(
                $this->server->validateAuthenticatedRequest((new PsrHttpFactory)->createRequest($request))
            );
        } catch (OAuthServerException) {
            throw new AuthenticationException;
        }

        $clientId = (string) $token->oauth_client_id;
        $userId = (string) $token->oauth_user_id;

        $site = Site::with('client')->where('client_id', $clientId)->first();

        if ($site === null || ! $site->enabled || $site->client === null || $site->client->revoked) {
            throw new AuthenticationException;
        }

        // A site's own token has no member; its subject is blank or the client itself
        $isSiteToken = $userId === '' || $userId === $clientId;

        if ($isSiteToken !== ($kind === 'site')) {
            throw new AuthenticationException;
        }

        if (! $isSiteToken) {
            // Digits only: the database would read "1234567-..." as the number 1234567
            $user = ctype_digit($userId) ? User::find((int) $userId) : null;

            if ($user === null || ! $user->isActive()) {
                throw new AuthenticationException;
            }

            $request->attributes->set('account', $user);
        }

        $request->attributes->set('site', $site);

        return $next($request);
    }
}
