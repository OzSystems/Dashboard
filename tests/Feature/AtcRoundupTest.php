<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AtcRoundup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AtcRoundupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'discord.api' => 'https://discord.test/api',
            'discord.bot_token' => 'bot-token',
            'discord.roundup' => [
                'api_url' => 'https://api.ozserver.test',
                'token' => 'ozs_pac_key',
                'division' => 'PAC',
                'channel' => 'stats-1',
            ],
        ]);
    }

    public function test_durations_read_as_hours_and_minutes(): void
    {
        $this->assertSame('25h 22m', AtcRoundup::duration(1522));
        $this->assertSame('13h 33m', AtcRoundup::duration(813));
        $this->assertSame('1h 05m', AtcRoundup::duration(65));
        $this->assertSame('361h 50m', AtcRoundup::duration(21710));
        $this->assertSame('42m', AtcRoundup::duration(42));
        $this->assertSame('0m', AtcRoundup::duration(0));
    }

    public function test_the_week_is_posted_in_the_stats_channel_by_the_bot(): void
    {
        $member = User::factory()->create(['id' => 1342084, 'fname' => 'Joshua', 'lname' => 'Micallef'])->refresh();
        $member->userPreferences->update(['name_format' => 2]);
        $private = User::factory()->create(['id' => 1796796, 'fname' => 'Hidden', 'lname' => 'Person'])->refresh();
        $private->userPreferences->update(['name_format' => 0]);
        Http::fake([
            'api.ozserver.test/*' => Http::response($this->week()),
            'discord.test/api/channels/stats-1/messages' => Http::response(['id' => 'm-1']),
        ]);

        $this->artisan('discord:atc-roundup', ['--to' => '2026-12-13 18:00'])->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.ozserver.test/stats/PAC/roundup?')
            && $request['from'] === '2026-12-06T07:00:00Z' && $request['to'] === '2026-12-13T07:00:00Z'
            && $request->hasHeader('Authorization', 'Bearer ozs_pac_key'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/users/@me/channels'));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.test/api/channels/stats-1/messages'
            && $request->hasHeader('Authorization', 'Bot bot-token') && $request['allowed_mentions']['parse'] === []);
        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->first(fn (Request $request) => str_ends_with($request->url(), '/channels/stats-1/messages'))['content'];

        // Plain markdown, for Discord to format.
        $this->assertStringStartsWith("## 📡 ATC Weekly Roundup\n-# Sun 6 – Sun 13 December 2026 · VATPAC\n", $sent);
        $this->assertStringContainsString('**361h 50m** of ATC across **279 sessions** by **77 controllers**', $sent);
        $this->assertStringContainsString('Average session **1h 22m** · Busiest day **Sun 13 Dec** (88h 10m)', $sent);
        $this->assertStringContainsString('Aerodrome **190h 00m** · Approach **100h 00m** · Enroute **71h 50m**', $sent);
        // Named as the member chose, or as VATSIM gave it, or by CID alone; never tagged.
        $this->assertStringContainsString('1️⃣ **Joshua M - 1342084** — 25h 22m · 13 sessions', $sent);
        $this->assertStringContainsString('2️⃣ **Flynn Someone - 1757414** — 22h 18m · 1 session', $sent);
        $this->assertStringContainsString('1️⃣ **1796796** — 13h 33m on PH\_TWR 👑 **new record**', $sent);
        $this->assertStringContainsString("### 📍 Most-worked positions\n", $sent);
        $this->assertStringContainsString('3️⃣ **SY\_GND** — 30h 30m · 27 sessions', $sent);
        $this->assertStringContainsString('🏷️ Most tags in one session: **57** by Joshua M - 1342084 on ML-GUN\_CTR', $sent);
        $this->assertStringContainsString('📈 Most tags at once: **14** by Flynn Someone - 1757414 on SY\_APP', $sent);
        // In Sydney's time: 09:30z is 20:30 AEDT.
        $this->assertStringContainsString('🎧 Peak controllers online: **19** at 20:30 Sat 12 Dec', $sent);
        $this->assertStringNotContainsString('handoffs', $sent);
        $this->assertStringNotContainsString('plugin', $sent);
        $this->assertStringNotContainsString('4️⃣', $sent);
        $this->assertStringNotContainsString('Hidden', $sent);
        $this->assertStringNotContainsString('<@', $sent);
    }

    public function test_it_can_go_to_someone_by_direct_message_instead(): void
    {
        Http::fake([
            'api.ozserver.test/*' => Http::response($this->week()),
            'discord.test/api/users/@me/channels' => Http::response(['id' => 'dm-1']),
            'discord.test/api/channels/dm-1/messages' => Http::response(['id' => 'm-1']),
        ]);

        $this->artisan('discord:atc-roundup', ['--user' => ['42']])->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/users/@me/channels') && $request['recipient_id'] === '42');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/channels/dm-1/messages'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/channels/stats-1/'));
    }

    public function test_a_dry_run_sends_nothing(): void
    {
        Http::fake(['api.ozserver.test/*' => Http::response($this->week())]);

        $this->artisan('discord:atc-roundup', ['--dry-run' => true])
            ->expectsOutputToContain('ATC Weekly Roundup')
            ->assertSuccessful();

        Http::assertSentCount(1);
    }

    public function test_it_fails_without_the_ozserver_key(): void
    {
        config(['discord.roundup.token' => null]);
        Http::fake();

        $this->artisan('discord:atc-roundup')->assertFailed();

        Http::assertNothingSent();
    }

    private function week(): array
    {
        return [
            'division' => ['code' => 'PAC', 'name' => 'VATPAC'],
            'total' => ['minutes' => 21710, 'sessions' => 279, 'controllers' => 77, 'average_minutes' => 82],
            'top_controllers' => [
                ['cid' => 1342084, 'name' => 'Joshua Micallef', 'sessions' => 13, 'minutes' => 1522],
                ['cid' => 1757414, 'name' => 'Flynn Someone', 'sessions' => 1, 'minutes' => 1338],
                ['cid' => 1796796, 'name' => null, 'sessions' => 2, 'minutes' => 1070],
                ['cid' => 1000001, 'name' => null, 'sessions' => 1, 'minutes' => 60],
            ],
            'top_sessions' => [
                ['cid' => 1796796, 'name' => 'Hidden Person', 'callsign' => 'PH_TWR', 'minutes' => 813, 'record' => true],
                ['cid' => 1342084, 'name' => null, 'callsign' => 'ML-GUN_CTR', 'minutes' => 328, 'record' => false],
            ],
            'top_positions' => [
                ['callsign' => 'SY_TWR', 'sessions' => 25, 'minutes' => 2727],
                ['callsign' => 'ML_APP', 'sessions' => 15, 'minutes' => 1482],
                ['callsign' => 'SY_GND', 'sessions' => 27, 'minutes' => 1830],
            ],
            'previous_record_minutes' => 700,
            'types' => ['ADC' => 11400, 'TCU' => 6000, 'ENR' => 4310],
            'most_tags' => ['cid' => 1342084, 'name' => null, 'callsign' => 'ML-GUN_CTR', 'count' => 57],
            'peak_tags' => ['cid' => 1757414, 'name' => 'Flynn Someone', 'callsign' => 'SY_APP', 'count' => 14],
            'peak_online' => ['count' => 19, 'at' => '2026-12-12T09:30:00Z'],
            'busiest_day' => ['date' => '2026-12-13', 'minutes' => 5290],
        ];
    }
}
