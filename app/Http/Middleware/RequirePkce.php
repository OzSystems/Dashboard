<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Passport only asks for PKCE from clients without a secret. Here every sign in has to use it, and state. */
class RequirePkce
{
    public function handle(Request $request, Closure $next): Response
    {
        $valid = $request->query('response_type') === 'code'
            && $request->filled(['code_challenge', 'state', 'redirect_uri'])
            && $request->query('code_challenge_method') === 'S256';

        abort_unless($valid, 400, 'This sign in request is not valid.');

        return $next($request);
    }
}
