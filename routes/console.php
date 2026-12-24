<?php

use Illuminate\Support\Facades\Schedule;

// Discord roles and nicknames, every 10 minutes (:03, :13, ...: clear of the sites' five-minute syncs) - only where
// DISCORD_SYNC_ENABLED is on
Schedule::command('discord:sync-roles')
    ->cron('3-59/10 * * * *')
    ->when(fn () => (bool) config('discord.sync.enabled'))
    ->withoutOverlapping(30); // minutes: a run that was killed holds up the next ones no longer than this

// The weekly ATC roundup, as a direct message from the bot - only once the OzServer key is set
Schedule::command('discord:atc-roundup')
    ->weeklyOn(0, '08:07')
    ->timezone('UTC')
    ->when(fn () => filled(config('discord.roundup.token')))
    ->withoutOverlapping();

// The weekly pilot roundup from OzPAX, Sundays at 08:01 UTC - only once the OzPAX key is set
Schedule::command('discord:pilot-roundup')
    ->weeklyOn(0, '08:02')
    ->timezone('UTC')
    ->when(fn () => filled(config('discord.pilot_roundup.token')))
    ->withoutOverlapping();

// Clear out used sign-in codes and tokens
Schedule::command('passport:purge')->daily();
