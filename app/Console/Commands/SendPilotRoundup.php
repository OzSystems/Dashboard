<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Discord;
use App\Support\PilotRoundup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('discord:pilot-roundup
    {--to= : End of the week, in Sydney time (now by default)}
    {--user=* : Discord user IDs to send it to (DISCORD_PILOT_ROUNDUP_RECIPIENTS by default)}
    {--data= : Read the figures from this JSON file instead of OzPAX}
    {--dry-run : Show the message without sending it}')]
#[Description('Send the weekly pilot roundup from OzPAX to Discord, as a direct message from the bot')]
class SendPilotRoundup extends Command
{
    public function handle(Discord $discord): int
    {
        $config = config('discord.pilot_roundup');
        $to = $this->option('to')
            ? CarbonImmutable::parse((string) $this->option('to'), 'Australia/Sydney')
            : CarbonImmutable::now('Australia/Sydney');
        $from = $to->subDays(7);

        try {
            $data = $this->option('data')
                ? json_decode((string) file_get_contents((string) $this->option('data')), true, flags: JSON_THROW_ON_ERROR)
                : $this->figures($config, $from, $to);
        } catch (Throwable $e) {
            report($e);
            $this->error('Could not read the week\'s figures: '.$e->getMessage());

            return self::FAILURE;
        }

        // Sent as a markdown code block: the raw text, ready to copy and post in a channel. Four of each, or
        // three where long names would take four past what Discord allows.
        $names = $this->names($data);
        foreach ([4, 3] as $top) {
            $block = "```markdown\n".PilotRoundup::message($data, $names, $from, $to, $top)."\n```";
            if (mb_strlen($block) <= 2000) {
                break;
            }
        }
        if (mb_strlen($block) > 2000) {
            $this->error('The message is longer than Discord allows (2000 characters).');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->line($block);

            return self::SUCCESS;
        }

        $recipients = array_values(array_filter($this->option('user') ?: $config['recipients']));
        if ($recipients === []) {
            $this->error('Nobody to send it to (DISCORD_PILOT_ROUNDUP_RECIPIENTS).');

            return self::FAILURE;
        }

        $failed = 0;
        foreach ($recipients as $recipient) {
            try {
                $discord->sendDirectMessage((string) $recipient, $block);
                $this->info("Sent to {$recipient}.");
            } catch (RequestException|ConnectionException $e) {
                report($e);
                $this->error("Could not send it to {$recipient}: ".$e->getMessage());
                $failed++;
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function figures(array $config, CarbonImmutable $from, CarbonImmutable $to): array
    {
        abort_if(blank($config['token']), 500, 'OZPAX_STATS_TOKEN is not set.');

        return Http::baseUrl(rtrim((string) $config['api_url'], '/'))
            ->acceptJson()->timeout(30)->withToken((string) $config['token'])
            ->get('/api/v1/roundup', [
                'from' => $from->utc()->toIso8601ZuluString(),
                'to' => $to->utc()->toIso8601ZuluString(),
            ])->throw()->json();
    }

    /**
     * The name each member here has chosen to show (null for CID only), by CID.
     *
     * @return array<int, string|null>
     */
    private function names(array $data): array
    {
        $cids = collect([...($data['most_flights'] ?? []), ...($data['longest_flights'] ?? []), ...($data['longest_time'] ?? []), ...array_filter([$data['most_airports'] ?? null])])
            ->pluck('cid')->map(fn ($cid) => (int) $cid)->unique()->values();

        try {
            return User::with('userPreferences')->whereIn('id', $cids)->get()
                ->mapWithKeys(function (User $user) {
                    $name = $user->fullName('FL');

                    return [(int) $user->id => $name === (string) $user->id ? null : $name];
                })->all();
        } catch (Throwable $e) {
            // Without the accounts, every pilot is named by CID (OzPAX keeps no names).
            report($e);
            $this->warn('Could not read the accounts here; pilots are named by CID.');

            return [];
        }
    }
}
