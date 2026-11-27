<?php

// The sites that sign in through OzSystems, shown on the homepage
return [
    'projects' => [
        'ozbays' => [
            'name' => 'OzBays',
            'tagline' => 'Live bay allocation',
            'description' => 'Automatic gate and bay assignments for VATSIM flights into Australian and Oceania airports, with a live map and airport boards.',
            'url' => env('OZBAYS_URL'),
            'logo' => 'img/projects/ozbays.png',
            'accent' => '#38bdf8',
        ],
        'ozserver' => [
            'name' => 'OzServer',
            'tagline' => 'vatSys coordination',
            'description' => 'A central authority server for vatSys that keeps airspace ownership and tag data consistent across every VATPAC controller.',
            'url' => env('OZSERVER_URL', 'https://ozserver.org'),
            'logo' => 'img/projects/ozserver.svg',
            'accent' => '#a78bfa',
        ],
        'ozpax' => [
            'name' => 'OzPAX',
            'tagline' => 'Passenger simulation',
            'description' => 'Turns real network traffic into individual passengers and cargo, each planning a journey and boarding real pilots\' aircraft.',
            'url' => env('OZPAX_URL'),
            'logo' => null,
            'accent' => '#34d399',
        ],
    ],
];
