<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * VATSIM Connect OAuth2 - the same flow and scopes OzBays has always used.
 */
class VatsimConnect
{
    public function authorizeUrl(string $state): string
    {
        return config('connect.endpoint').'/oauth/authorize?'.http_build_query([
            'client_id' => config('connect.client_id'),
            'redirect_uri' => config('connect.redirect'),
            'response_type' => 'code',
            'scope' => 'full_name vatsim_details email',
            'required_scopes' => 'vatsim_details',
            'state' => $state,
        ]);
    }

    /**
     * Swap an authorization code for the member's Connect profile (the `data` object from /api/user).
     *
     * @throws RuntimeException when Connect rejects the code or returns no usable profile
     */
    public function userFromCode(string $code): object
    {
        try {
            $token = Http::asForm()->acceptJson()->post(config('connect.endpoint').'/oauth/token', [
                'grant_type' => 'authorization_code',
                'client_id' => config('connect.client_id'),
                'client_secret' => config('connect.secret'),
                'redirect_uri' => config('connect.redirect'),
                'code' => $code,
            ])->throw()->json('access_token');

            $data = Http::acceptJson()->withToken((string) $token)
                ->get(config('connect.endpoint').'/api/user')
                ->throw()->object()->data ?? null;
        } catch (RequestException $e) {
            throw new RuntimeException('VATSIM Connect could not sign you in. Please try again.', previous: $e);
        }

        if (! isset($data->cid)) {
            throw new RuntimeException('There was an error processing data from VATSIM Connect (no CID).');
        }

        if (! isset($data->vatsim->rating)) {
            throw new RuntimeException('We cannot create an account without your VATSIM details. Please allow access to them when signing in.');
        }

        return $data;
    }
}
