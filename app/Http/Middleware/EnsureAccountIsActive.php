<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out suspended members, and sessions ended by "sign out everywhere". */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $ended = $user->sessions_valid_from !== null
            && (int) $request->session()->get('signed_in_at') < $user->sessions_valid_from->getTimestamp();

        if ($user->isActive() && ! $ended) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('error', $user->isActive()
            ? 'You were signed out. Please sign in again.'
            : 'Your account has been suspended.');
    }
}
