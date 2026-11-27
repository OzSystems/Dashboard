<?php

// VATSIM Connect (OAuth2) - the primary way to sign in
return [
    'client_id' => env('CONNECT_CLIENT_ID'),
    'secret' => env('CONNECT_SECRET'),
    'redirect' => env('CONNECT_REDIRECT_URI', rtrim((string) env('APP_URL'), '/').'/auth/connect/validate'),
    'endpoint' => env('CONNECT_ENDPOINT', env('APP_ENV') === 'production' ? 'https://auth.vatsim.net' : 'https://auth-dev.vatsim.net'),
];
