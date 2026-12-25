<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * VATSIM's datafeed, downloaded here (vatsim:feed) for every site on this server. OzBays and OzPAX read the file
 * straight from disk: its path is their VATSIM_FEED_FILE.
 */
class VatsimFeed
{
    private const STATUS_URL = 'https://status.vatsim.net/status.json';

    private const ADDRESS_KEY = 'vatsim.feed_address';

    public function file(): string
    {
        return storage_path('app/private/vatsim-data.json');
    }

    /** @throws RuntimeException if it could not be downloaded or saved; the last one is then left as it was */
    public function download(): void
    {
        try {
            // Asked for compressed, it is a quarter of the size
            $json = Http::withHeaders(['Accept-Encoding' => 'gzip'])->connectTimeout(4)->timeout(10)
                ->get($this->address())->throw()->body();

            if (! is_array(json_decode($json)?->pilots ?? null)) {
                throw new RuntimeException('it was not the feed');
            }
        } catch (Throwable $e) {
            Cache::forget(self::ADDRESS_KEY); // in case it has moved

            throw new RuntimeException("Could not download the VATSIM feed: {$e->getMessage()}", previous: $e);
        }

        // Swapped in whole, so a site never reads half a file
        $new = $this->file().'.'.getmypid();
        File::ensureDirectoryExists(dirname($new));

        if (@file_put_contents($new, $json) !== strlen($json) || ! @rename($new, $this->file())) {
            @unlink($new);

            throw new RuntimeException('Could not save the VATSIM feed to '.$this->file());
        }
    }

    /** Where VATSIM says the feed is. It hardly ever moves, so it is asked for once a day. */
    private function address(): string
    {
        return Cache::remember(self::ADDRESS_KEY, now()->addDay(), fn () => Http::connectTimeout(4)->timeout(5)
            ->get(self::STATUS_URL)->throw()->json('data.v3.0') ?? throw new RuntimeException('no address given'));
    }
}
