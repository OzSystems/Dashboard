<?php

use Illuminate\Support\Facades\Schedule;

// Discord roles and nicknames, hourly - only where DISCORD_SYNC_ENABLED is on
Schedule::command('discord:sync-roles')
    ->hourlyAt(10)
    ->when(fn () => (bool) config('discord.sync.enabled'))
    ->withoutOverlapping();

// Clear out used sign-in codes and tokens
Schedule::command('passport:purge')->daily();
