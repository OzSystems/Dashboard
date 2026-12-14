<?php

use Illuminate\Support\Facades\Schedule;

// Discord roles and nicknames, hourly - only where DISCORD_SYNC_ENABLED is on
Schedule::command('discord:sync-roles')
    ->hourlyAt(10)
    ->when(fn () => (bool) config('discord.sync.enabled'))
    ->withoutOverlapping();

// The weekly ATC roundup, as a direct message from the bot - only once the OzServer key is set
Schedule::command('discord:atc-roundup')
    ->weeklyOn(0, '18:00')
    ->timezone('Australia/Sydney')
    ->when(fn () => filled(config('discord.roundup.token')))
    ->withoutOverlapping();

// Clear out used sign-in codes and tokens
Schedule::command('passport:purge')->daily();
