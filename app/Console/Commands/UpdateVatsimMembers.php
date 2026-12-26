<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\VatsimMembers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;

#[Signature('vatsim:update-members {cid? : Only this member} {--dry-run : Show what VATSIM sends without saving it}')]
#[Description("Update every account's ratings, region and division from VATSIM")]
class UpdateVatsimMembers extends Command
{
    /** Seconds between members, as we have no API key. */
    private const PAUSE = 7;

    /** Seconds to wait when VATSIM says we are asking too often. */
    private const TOO_MANY_PAUSE = 60;

    /** Failures in a row before giving up until the next run: VATSIM is down, not one member's problem. */
    private const GIVE_UP_AFTER = 5;

    /** Accounts for the system itself, which are not VATSIM members. */
    private const SYSTEM_USERS = [0, 1];

    /** Times to try each member. VATSIM answers HTTP 500 to about 1 in 8 at random, and is fine when asked again. */
    private const TRIES = 3;

    public function handle(VatsimMembers $vatsim): int
    {
        $cid = $this->argument('cid');
        $dryRun = (bool) $this->option('dry-run');

        if ($cid !== null && ! ctype_digit($cid)) {
            $this->error('The CID must be a number.');

            return self::FAILURE;
        }

        // Longest since checked first, so a run that was cut short is finished by the next one
        $cids = $cid !== null && $dryRun
            ? collect([(int) $cid])
            : User::where('deleted', false)
                ->whereNotIn('id', self::SYSTEM_USERS)
                ->when($cid !== null, fn ($query) => $query->whereKey($cid))
                ->when(! $dryRun, fn ($query) => $query->orderByRaw('vatsim_checked_at is not null')->orderBy('vatsim_checked_at'))
                ->orderBy('id')
                ->pluck('id');

        if ($cid !== null && $cids->isEmpty()) {
            $this->error("There is no active account for {$cid}.");

            return self::FAILURE;
        }

        $updated = $missing = $inARow = 0;
        $tries = [];
        $failed = []; // CID => why, for those that have not worked yet
        $queue = $cids->all();

        // Those that fail go to the back of the queue, to be tried again after everyone else
        while ($queue !== []) {
            $id = array_shift($queue);

            if ($tries !== []) {
                Sleep::for(self::PAUSE)->seconds();
            }

            $tries[$id] = ($tries[$id] ?? 0) + 1;

            try {
                $member = $this->find($vatsim, $id);
                $inARow = 0;
                unset($failed[$id]);
            } catch (RuntimeException $e) {
                $failed[$id] = $e->getMessage();
                $again = $tries[$id] < self::TRIES;
                $this->warn("{$id}: {$e->getMessage()}".($again ? ', will try again' : ''));

                if (++$inARow === self::GIVE_UP_AFTER) {
                    $this->error('Stopped, as VATSIM keeps failing.');
                    break;
                }

                if ($again) {
                    $queue[] = $id;
                }

                continue;
            }

            if ($member === null) {
                $missing++;
                $this->warn("{$id}: VATSIM has no such member");
            } else {
                $updated++;
                $this->line("{$id}: ".json_encode($member));
            }

            if (! $dryRun) {
                $vatsim->save($id, $member);
            }
        }

        foreach ($failed as $id => $why) {
            Log::warning("vatsim:update-members: {$id}: {$why}, after {$tries[$id]} tries");
        }

        $this->info(($dryRun ? 'Not saved. ' : '')."{$updated} found, {$missing} not on VATSIM, ".count($failed)." failed, of {$cids->count()}.");

        return $failed !== [] ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string, mixed>|null */
    private function find(VatsimMembers $vatsim, int $cid): ?array
    {
        try {
            return $vatsim->find($cid);
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 429) {
                throw $e;
            }

            Sleep::for(self::TOO_MANY_PAUSE)->seconds();

            return $vatsim->find($cid);
        }
    }
}
