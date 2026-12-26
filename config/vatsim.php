<?php

/*
 * VATSIM's ratings, by the number its member API uses: [short name, long name], as in VATSIM's datafeed.
 * Third is its badge's colour (.badge-rating-* in site.css), to match its Discord role; none for ratings without a role.
 */
return [
    'ratings' => [
        -1 => ['INAC', 'Inactive'],
        0 => ['SUS', 'Suspended'],
        1 => ['OBS', 'Observer'],
        2 => ['S1', 'Tower Trainee', 'student'],
        3 => ['S2', 'Tower Controller', 'student'],
        4 => ['S3', 'Senior Student', 'student'],
        5 => ['C1', 'Enroute Controller', 'controller'],
        6 => ['C2', 'Controller 2', 'controller'],
        7 => ['C3', 'Senior Controller', 'controller'],
        8 => ['I1', 'Instructor', 'instructor'],
        9 => ['I2', 'Instructor 2', 'instructor'],
        10 => ['I3', 'Senior Instructor', 'instructor'],
        11 => ['SUP', 'Supervisor', 'staff'],
        12 => ['ADM', 'Administrator', 'staff'],
    ],

    'pilot_ratings' => [
        0 => ['NEW', 'Basic Member'],
        1 => ['PPL', 'Private Pilot License', 'pilot'],
        3 => ['IR', 'Instrument Rating', 'pilot'],
        7 => ['CMEL', 'Commercial Multi-Engine License', 'pilot'],
        15 => ['ATPL', 'Airline Transport Pilot License', 'pilot'],
        31 => ['FI', 'Flight Instructor', 'pilot'],
        63 => ['FE', 'Flight Examiner', 'pilot'],
    ],

    'military_ratings' => [
        0 => ['M0', 'No Military Rating'],
        1 => ['M1', 'Military Pilot License', 'military'],
        3 => ['M2', 'Military Instrument Rating', 'military'],
        7 => ['M3', 'Military Multi-Engine Rating', 'military'],
        15 => ['M4', 'Military Mission Ready Pilot', 'military'],
    ],
];
