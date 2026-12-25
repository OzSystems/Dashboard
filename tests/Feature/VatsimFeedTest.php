<?php

namespace Tests\Feature;

use App\Services\VatsimFeed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class VatsimFeedTest extends TestCase
{
    private string $storage;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = sys_get_temp_dir().'/vatsim-feed-'.uniqid();
        $this->app->useStoragePath($this->storage);
        $this->file = app(VatsimFeed::class)->file();
        config(['cache.default' => 'array']);
        Cache::flush();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    private function fakeVatsim(mixed ...$feeds): void
    {
        $sequence = Http::sequence();
        foreach ($feeds as $feed) {
            is_int($feed) ? $sequence->pushStatus($feed) : $sequence->push($feed);
        }

        Http::fake([
            'status.vatsim.net/*' => Http::response(['data' => ['v3' => ['https://data.vatsim.test/feed.json']]]),
            'data.vatsim.test/*' => $sequence,
        ]);
    }

    private function feed(string $callsign): array
    {
        return ['pilots' => [['callsign' => $callsign]]];
    }

    public function test_it_saves_the_feed_every_fifteen_seconds_for_a_minute(): void
    {
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        $this->fakeVatsim($this->feed('QFA1'), $this->feed('QFA2'), $this->feed('QFA3'), $this->feed('QFA4'));

        $this->artisan('vatsim:feed')->assertSuccessful();

        $this->assertStringContainsString('QFA4', File::get($this->file));
        $this->assertCount(1, File::files(dirname($this->file)));
        Sleep::assertSleptTimes(3);
        Http::assertSentCount(5); // the address once, and four feeds
    }

    public function test_a_failed_download_leaves_the_last_feed_and_the_next_one_still_runs(): void
    {
        $this->fakeVatsim($this->feed('QFA1'), 503, 'not the feed', $this->feed('QFA2'));

        $this->artisan('vatsim:feed --once')->assertSuccessful()->expectsOutputToContain('vatsim-data.json');
        foreach (range(1, 2) as $attempt) {
            $this->artisan('vatsim:feed --once')->assertFailed();
            $this->assertStringContainsString('QFA1', File::get($this->file));
        }
        $this->artisan('vatsim:feed --once')->assertSuccessful();
        $this->assertStringContainsString('QFA2', File::get($this->file));
    }

    public function test_it_is_scheduled_in_the_background_so_nothing_else_holds_it_up(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'vatsim:feed'));

        $this->assertSame('* * * * *', $event?->expression);
        $this->assertTrue($event->runInBackground);
    }
}
