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

    // Role given when a member joins the server through their profile (OzBays: Pilot / Member)
    'member_role' => env('DISCORD_MEMBER_ROLE', '1454245409169080512'),

    'api' => 'https://discord.com/api/v10',
];
