<?php

use Illuminate\Support\Facades\Schedule;

// VATSIM's datafeed, every 15 seconds, for OzBays and OzPAX to read. In the background, so that a long task below never
// holds it up.
Schedule::command('vatsim:feed')->everyMinute()->runInBackground();

// Everyone's ratings, region and division from VATSIM, at 16:25 UTC (the middle of the Australian night). 7 seconds each, so in
// the background: 107 members take about 13 minutes. Their Discord rating roles follow in the next role sync, below.
Schedule::command('vatsim:update-members')->dailyAt('16:25')->withoutOverlapping(120)->runInBackground();

// Discord roles and nicknames, every 10 minutes (:03, :13, ...: clear of the sites' five-minute syncs) - only where
// DISCORD_SYNC_ENABLED is on
Schedule::command('discord:sync-roles')
    ->cron('3-59/10 * * * *')
    ->when(fn () => (bool) config('discord.sync.enabled'))
    ->withoutOverlapping(30); // minutes: a run that was killed holds up the next ones no longer than this

// The weekly ATC roundup, posted by the bot in the stats channel - only once the OzServer key is set
Schedule::command('discord:atc-roundup')
    ->weeklyOn(0, '08:07')
    ->timezone('UTC')
    ->when(fn () => filled(config('discord.roundup.token')))
    ->withoutOverlapping();

// The weekly pilot roundup from OzPAX, posted in the same channel, Sundays at 08:01 UTC - only once the OzPAX key is set
Schedule::command('discord:pilot-roundup')
    ->weeklyOn(0, '08:02')
    ->timezone('UTC')
    ->when(fn () => filled(config('discord.pilot_roundup.token')))
    ->withoutOverlapping();

// Clear out used sign-in codes and tokens
Schedule::command('passport:purge')->daily();
