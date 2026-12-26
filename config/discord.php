<?php

/*
 * Discord OAuth2 (sign in with a linked account, link/unlink) and the bot used to add members to the server.
 * Register each redirect below in the Discord application's OAuth2 settings:
 *   {APP_URL}/auth/discord/callback        (sign in)
 *   {APP_URL}/profile/discord/callback     (link account / join server)
 */
return [
    'client_id' => env('DISCORD_CLIENT_ID'),
    'client_secret' => env('DISCORD_CLIENT_SECRET'),
    'bot_token' => env('DISCORD_BOT_TOKEN'),
    'guild_id' => env('DISCORD_GUILD_ID'),
    'invite_url' => env('DISCORD_INVITE_URL'),

    // Role given when a member joins the server through their profile (the VATSIM Member role's Discord role)
    'member_role' => env('DISCORD_MEMBER_ROLE', '1454245409169080512'),

    'api' => 'https://discord.com/api/v10',

    /*
     * Sync of Discord roles, every 10 minutes, and nicknames from accounts here (php artisan discord:sync-roles).
     * The Discord role for each OzSystems role is set on the website, under Roles.
     */
    'sync' => [
        // Keep off anywhere that does not hold the full, live set of accounts
        'enabled' => env('DISCORD_SYNC_ENABLED', false),

        // Stop if more members than this would newly be marked as not linked - accounts are probably missing
        'max_newly_unlinked' => env('DISCORD_SYNC_MAX_NEWLY_UNLINKED', 10),

        // Channel for the summary message (blank for none)
        'log_channel' => env('DISCORD_LOG_CHANNEL'),

        // Opt-in news roles, by the user_preferences column that turns them on
        'news_roles' => [
            'news_general' => '1528300580697669734',
            'ozbays_updates' => '1528300646372081724',
            'ozserver_updates' => '1585650249840721982',
            'ozpax_updates' => '1585650199601094686',
        ],

        // VATSIM ratings (vatsim:update-members), by the users column that has the rating and VATSIM's number for it.
        // Any other rating, such as Observer, a new pilot or no military rating, has no role.
        'rating_roles' => [
            'vatsim_rating' => [
                2 => '1586372202117333012', // S1
                3 => '1586372196446507098', // S2
                4 => '1586372190767546490', // S3
                5 => '1586372184585015386', // C1/C3
                6 => '1586372184585015386',
                7 => '1586372184585015386',
                8 => '1586372176959770634', // I1/I3
                9 => '1586372176959770634',
                10 => '1586372176959770634',
                11 => '1586372171175825472', // SUP
                12 => '1586372160526753894', // ADM
            ],
            'vatsim_pilot_rating' => [
                1 => '1586373365919256676', // PPL
                3 => '1586373360324055233', // IR
                7 => '1586373352401141800', // CMEL
                15 => '1586373345526423562', // ATPL
                31 => '1586373339453198467', // FI
                63 => '1586373333472120993', // FE
            ],
            'vatsim_military_rating' => [
                1 => '1586372225433468928', // M1
                3 => '1586372218886037516', // M2
                7 => '1586372213538558033', // M3
                15 => '1586372207808880770', // M4
            ],
        ],

        // Given to anyone in the server without a linked account
        'unlinked_role' => '1528300889008373910',

        // A hidden role for everyone the bot's /relink is for: members not linked, and linked members whose Discord
        // sign-in is not kept here yet. Blank for none. The bot's DISCORD_RELINK_ROLE must be the same role.
        'relink_role' => env('DISCORD_RELINK_ROLE', '1585572054155923538'),

        // Where members are told they have lost access when their DMs are closed: a channel only members with the
        // not-linked role can see. Blank for DMs only.
        'unlinked_channel' => env('DISCORD_UNLINKED_CHANNEL', '1585571106926891080'),

        // Never touched: Discord does not let bots edit the server owner, and the bot leaves itself alone
        'excluded_ids' => [
            '1448828624621928508', // bot
            '200426385863344129', // server owner
        ],
    ],

    /*
     * The weekly ATC roundup (php artisan discord:atc-roundup), Sundays at 18:00 Sydney time: the week's
     * coverage from the OzServer API, posted by the bot in the stats channel. Off until
     * OZSERVER_STATS_TOKEN - a division key made in the OzServer console (Divisions) - is set.
     */
    'roundup' => [
        'api_url' => env('OZSERVER_API_URL', 'https://api.ozserver.org'),
        'token' => env('OZSERVER_STATS_TOKEN'),
        'division' => env('OZSERVER_ROUNDUP_DIVISION', 'PAC'),
        'channel' => env('DISCORD_ROUNDUP_CHANNEL', '1584010126430310471'),
    ],

    /*
     * The weekly pilot roundup (php artisan discord:pilot-roundup), Sundays at 08:01 UTC: the week's
     * flights from OzPAX, posted by the bot in the stats channel. Off until
     * OZPAX_STATS_TOKEN - the same value as OzPAX's OZPAX_ROUNDUP_TOKEN - is set.
     */
    'pilot_roundup' => [
        'api_url' => env('OZPAX_API_URL') ?: (env('OZPAX_URL') ?: 'https://ozpax.org'),
        'token' => env('OZPAX_STATS_TOKEN'),
        'channel' => env('DISCORD_ROUNDUP_CHANNEL', '1584010126430310471'),
    ],
];
