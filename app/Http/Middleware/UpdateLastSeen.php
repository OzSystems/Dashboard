<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UpdateLastSeen
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Only once an hour, to avoid a write on every request
        if ($user && (! $user->last_seen || $user->last_seen->lt(now()->subHour()))) {
            $user->forceFill(['last_seen' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
