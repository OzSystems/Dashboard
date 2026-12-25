<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Discord;
use App\Support\AtcRoundup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('discord:atc-roundup
    {--to= : End of the week, in Sydney time (now by default)}
    {--user=* : Send it to these Discord user IDs by direct message, instead of posting it in the channel}
    {--data= : Read the figures from this JSON file instead of the OzServer API}
    {--dry-run : Show the message without sending it}')]
#[Description('Post the weekly ATC roundup from the OzServer API in the Discord stats channel, as the bot')]
class SendAtcRoundup extends Command
{
    public function handle(Discord $discord): int
    {
        $config = config('discord.roundup');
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

        $message = AtcRoundup::message($data, $this->names($data), $from, $to);
        if (mb_strlen($message) > 2000) {
            $this->error('The message is longer than Discord allows (2000 characters).');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->line($message);

            return self::SUCCESS;
        }

        $users = array_filter($this->option('user'));
        $recipients = $users ?: array_filter([$config['channel']]);
        if ($recipients === []) {
            $this->error('No channel to post it in (DISCORD_ROUNDUP_CHANNEL).');

            return self::FAILURE;
        }

        $failed = 0;
        foreach ($recipients as $recipient) {
            try {
                $users
                    ? $discord->sendDirectMessage((string) $recipient, $message)
                    : $discord->sendMessage((string) $recipient, $message);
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
        abort_if(blank($config['token']), 500, 'OZSERVER_STATS_TOKEN is not set.');

        return Http::baseUrl(rtrim((string) $config['api_url'], '/'))
            ->acceptJson()->timeout(30)->withToken((string) $config['token'])
            ->get('/stats/'.rawurlencode((string) $config['division']).'/roundup', [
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
        $cids = collect([...($data['top_controllers'] ?? []), ...($data['top_sessions'] ?? [])])
            ->pluck('cid')->map(fn ($cid) => (int) $cid)->unique()->values();

        try {
            return User::with('userPreferences')->whereIn('id', $cids)->get()
                ->mapWithKeys(function (User $user) {
                    $name = $user->fullName('FL');

                    return [(int) $user->id => $name === (string) $user->id ? null : $name];
                })->all();
        } catch (Throwable $e) {
            // Without the accounts, everyone is named as VATSIM gave it.
            report($e);
            $this->warn('Could not read the accounts here; names are VATSIM\'s.');

            return [];
        }
    }
}
