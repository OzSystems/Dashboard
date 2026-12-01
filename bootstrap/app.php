<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            EnsureAccountIsActive::class,
            UpdateLastSeen::class,
        ]);
        // Someone sent here by one of our sites goes straight on to VATSIM, and then back to the site
        $middleware->redirectGuestsTo(fn (Request $request) => route($request->is('oauth/authorize') ? 'auth.connect.login' : 'login'));
        $middleware->redirectUsersTo(fn () => route('profile.show'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
