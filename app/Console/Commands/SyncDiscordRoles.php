<?php

namespace App\Console\Commands;

use App\Services\DiscordRoleSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('discord:sync-roles {--dry-run : Count what would change without changing anything}')]
#[Description('Sync Discord roles and nicknames with OzSystems accounts')]
class SyncDiscordRoles extends Command
{
    public function handle(DiscordRoleSync $sync): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! config('discord.sync.enabled')) {
            $this->error('The Discord sync is off here (DISCORD_SYNC_ENABLED). Use --dry-run to see what it would do.');

            return self::FAILURE;
        }

        try {
            $result = $sync->run($dryRun);
        } catch (RuntimeException $e) {
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Checked', 'Need changing', 'Updated', 'Failed', 'Newly not linked', 'Took Discord away', 'Told'], [array_values($result)]);

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
