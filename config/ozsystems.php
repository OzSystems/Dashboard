<?php

return [
    // The user_preferences each connected site is sent, by the site's key
    'site_settings' => [
        'ozbays' => ['hoppie_usage', 'news_general'],
    ],

    // Of those, the on/off settings members change on the site itself, which it saves here. Everything else is only
    // changed on the profile page.
    'site_editable_settings' => [
        'ozbays' => ['hoppie_usage'],
    ],

    // Where a role's members can use the attributes below, ticked on the role's page. The key is what sites are sent.
    'divisions' => [
        'PAC' => 'Pacific (VATPAC)',
        'USA' => 'United States (VATUSA)',
    ],

    // Attributes that only count in the divisions of the role that gives them, by the site's key
    'division_attributes' => [
        'ozbays' => [
            'approve changes', 'update status', 'view data', 'import airports', 'delete airports',
            'review applications', 'view assignment logs',
        ],
    ],

    // Shown on the homepage
    'projects' => [
        'ozbays' => [
            'name' => 'OzBays',
            'tagline' => 'Bay Assignment Tool',
            'description' => 'Automatic gate and bay assignments for VATSIM flights into Australian and Oceania airports, with a live map and airport boards.',
            'url' => env('OZBAYS_URL'),
            'logo' => 'img/projects/ozbays.svg',
            'accent' => '#ffd400',
        ],
        'ozserver' => [
            'name' => 'OzServer',
            'tagline' => 'vatSys Plugin',
            'description' => 'A central authority server for vatSys that keeps airspace ownership and tag data consistent across every VATPAC controller.',
            'url' => env('OZSERVER_URL', 'https://ozserver.org'),
            'logo' => 'img/projects/ozserver.svg',
            'accent' => '#5b8cff',
        ],
        'ozpax' => [
            'name' => 'OzPAX',
            'tagline' => 'Passenger Itinerary Simulator',
            'description' => 'Turns real network traffic into individual passenger itineraries, each planning a journey and boarding real pilots\' aircraft.',
            'url' => env('OZPAX_URL'),
            'logo' => 'img/projects/ozpax.svg',
            'accent' => '#ff8a5b',
        ],
    ],
];
