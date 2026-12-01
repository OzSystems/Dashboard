<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passport\Client;

/** The OAuth client belonging to one of our own sites. */
class SiteClient extends Client
{
    /** They are all our own sites, so members are never asked to approve the sign in. */
    public function skipsAuthorization(Authenticatable $user, array $scopes): bool
    {
        return true;
    }
}
