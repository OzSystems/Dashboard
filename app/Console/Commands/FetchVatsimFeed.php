<?php

namespace App\Console\Commands;

use App\Services\VatsimFeed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;

#[Signature('vatsim:feed {--once : Download it once, not every 15 seconds for a minute}')]
#[Description('Download VATSIM\'s datafeed for OzBays and OzPAX to read')]
class FetchVatsimFeed extends Command
{
    /** VATSIM publishes a new feed every 15 seconds. */
    private const INTERVAL = 15;

    public function handle(VatsimFeed $feed): int
    {
        $times = $this->option('once') ? 1 : intdiv(60, self::INTERVAL);
        $started = now();
        $failed = false;

        for ($i = 0; $i < $times; $i++) {
            if ($i > 0) {
                Sleep::until($started->copy()->addSeconds($i * self::INTERVAL));
            }

            try {
                $feed->download();
            } catch (RuntimeException $e) {
                $failed = true;
                Log::warning($e->getMessage());
                $this->error($e->getMessage());
            }
        }

        if (! $failed) {
            $this->info('Saved to '.$feed->file());
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
