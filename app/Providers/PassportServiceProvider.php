<?php

namespace App\Providers;

use DateInterval;
use Laravel\Passport\Bridge\AuthCodeRepository;
use Laravel\Passport\Bridge\RefreshTokenRepository;
use Laravel\Passport\PassportServiceProvider as BasePassportServiceProvider;
use League\OAuth2\Server\Grant\AuthCodeGrant;

/** Passport, but sign-in codes last one minute rather than ten. (Replaces Passport's own provider - see composer.json.) */
class PassportServiceProvider extends BasePassportServiceProvider
{
    protected function buildAuthCodeGrant(): AuthCodeGrant
    {
        return new AuthCodeGrant(
            $this->app->make(AuthCodeRepository::class),
            $this->app->make(RefreshTokenRepository::class),
            new DateInterval('PT1M')
        );
    }
}
