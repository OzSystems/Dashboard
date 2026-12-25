<?php

namespace App\Providers;

use App\Models\SiteClient;
use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Passport::ignoreRoutes(); // only the two we need, in routes/web.php
        Passport::$deviceCodeGrantEnabled = false; // no device sign-in here, so passport:purge has no table for it
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Passport::useClientModel(SiteClient::class);
        Passport::authorizationView(fn () => abort(403)); // consent is never asked for
        Passport::tokensExpireIn(CarbonInterval::minutes(5));
        Passport::clientCredentialsTokensExpireIn(CarbonInterval::minutes(15));
        Passport::refreshTokensExpireIn(CarbonInterval::minutes(5)); // sites are not allowed to use them

        // For "sign out everywhere" - also runs when someone is remembered
        Event::listen(Login::class, function () {
            if (request()->hasSession()) {
                request()->session()->put('signed_in_at', now()->getTimestamp());
            }
        });

        // Lead Developers have every attribute, including ones added later
        Gate::before(fn (User $user) => $user->isLeadDeveloper() ? true : null);
    }
}
