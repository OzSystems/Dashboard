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
     * coverage from the OzServer API, sent to each recipient as a direct message from the bot. Off until
     * OZSERVER_STATS_TOKEN - a division key made in the OzServer console (Divisions) - is set.
     */
    'roundup' => [
        'api_url' => env('OZSERVER_API_URL', 'https://api.ozserver.org'),
        'token' => env('OZSERVER_STATS_TOKEN'),
        'division' => env('OZSERVER_ROUNDUP_DIVISION', 'PAC'),
        'recipients' => array_filter(array_map('trim', explode(',', (string) env('DISCORD_ROUNDUP_RECIPIENTS', '200426385863344129')))),
    ],

    /*
     * The weekly pilot roundup (php artisan discord:pilot-roundup), Sundays at 08:01 UTC: the week's
     * flights from OzPAX, sent to each recipient as a direct message from the bot. Off until
     * OZPAX_STATS_TOKEN - the same value as OzPAX's OZPAX_ROUNDUP_TOKEN - is set.
     */
    'pilot_roundup' => [
        'api_url' => env('OZPAX_API_URL') ?: (env('OZPAX_URL') ?: 'https://ozpax.org'),
        'token' => env('OZPAX_STATS_TOKEN'),
        'recipients' => array_filter(array_map('trim', explode(',', (string) env('DISCORD_PILOT_ROUNDUP_RECIPIENTS', '200426385863344129')))),
    ],
];
