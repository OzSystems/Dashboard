<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PilotRoundup;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PilotRoundupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'discord.api' => 'https://discord.test/api',
            'discord.bot_token' => 'bot-token',
            'discord.pilot_roundup' => [
                'api_url' => 'https://ozpax.test',
                'token' => 'pax_key',
                'channel' => 'stats-1',
            ],
        ]);
    }

    public function test_the_week_is_posted_in_the_stats_channel_by_the_bot(): void
    {
        $member = User::factory()->create(['id' => 1342084, 'fname' => 'Joshua', 'lname' => 'Micallef'])->refresh();
        $member->userPreferences->update(['name_format' => 2]);
        $private = User::factory()->create(['id' => 1796796, 'fname' => 'Hidden', 'lname' => 'Person'])->refresh();
        $private->userPreferences->update(['name_format' => 0]);
        Http::fake([
            'ozpax.test/*' => Http::response(self::week()),
            'discord.test/api/channels/stats-1/messages' => Http::response(['id' => 'm-1']),
        ]);

        $this->artisan('discord:pilot-roundup', ['--to' => '2026-12-13 18:00'])->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://ozpax.test/api/v1/roundup?')
            && $request['from'] === '2026-12-06T07:00:00Z' && $request['to'] === '2026-12-13T07:00:00Z'
            && $request->hasHeader('Authorization', 'Bearer pax_key'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/users/@me/channels'));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.test/api/channels/stats-1/messages'
            && $request->hasHeader('Authorization', 'Bot bot-token') && $request['allowed_mentions']['parse'] === []);
        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->first(fn (Request $request) => str_ends_with($request->url(), '/channels/stats-1/messages'))['content'];

        // Opens as the ATC roundup does: the week in three lines
        $this->assertStringStartsWith("## ✈️ Pilot Weekly Roundup\n-# Sun 6 – Sun 13 December 2026 · VATPAC\n\n"
            ."**318h 40m** in the air across **214 flights** by **63 pilots**\n"
            ."Average flight **1h 29m** · Busiest day **Sat 12 Dec** (48 flights)\n"
            ."Domestic **280h 10m** · Inbound **20h 00m** · Outbound **18h 30m**\n\n### 🏆 Most flights\n", $sent);
        // Then the lists, in this order
        $order = array_map(fn ($title) => mb_strpos($sent, $title), ['### 🏆 Most flights', '### 🏙️ Busiest major airports', '### 🏘️ Busiest regional airports', '### 🔁 Busiest route pairs', '### 🛩️ Most flown aircraft', '### ✨ Highlights']);
        $this->assertNotContains(false, $order);
        $this->assertSame($order, collect($order)->sort()->values()->all());
        $this->assertStringNotContainsString('### 🛫 Longest flights', $sent);
        // Named as the member chose, or by CID alone; never tagged.
        $this->assertStringContainsString("### 🏆 Most flights\n1️⃣ **Joshua M - 1342084** — 9 flights · 13h 40m", $sent);
        $this->assertStringContainsString('2️⃣ **1796796** — 6 flights · 11h 40m', $sent);
        $this->assertStringContainsString('🛫 Longest flight: **1,772 nm** on QFA1 YSSY → YPPH by Joshua M - 1342084', $sent);
        // Four of each
        $this->assertStringContainsString('4️⃣ **1000001** — 2 flights · 2h 20m', $sent);
        $this->assertStringNotContainsString('5️⃣', $sent);
        $this->assertStringContainsString("### 🏙️ Busiest major airports\n1️⃣ **YSSY** Sydney — 131 movements (64 dep · 67 arr)\n2️⃣ **YMML** Melbourne", $sent);
        $this->assertStringContainsString('4️⃣ **YPPH** Perth — 40 movements (21 dep · 19 arr)', $sent);
        $this->assertStringContainsString("### 🏘️ Busiest regional airports\n1️⃣ **YSCB** Canberra — 30 movements (15 dep · 15 arr)", $sent);
        $this->assertStringContainsString("### 🔁 Busiest route pairs\n1️⃣ **YMML ↔ YSSY** — 41 flights · 26 pilots", $sent);
        $this->assertStringContainsString('4️⃣ **YMML ↔ YPAD** — 9 flights · 7 pilots', $sent);
        $this->assertStringContainsString('4️⃣ **E190** Embraer E190 — 11 flights · 14h 00m', $sent);
        $this->assertStringContainsString("### 🛩️ Most flown aircraft\n1️⃣ **B738** Boeing 737-800 — 71 flights · 98h 20m", $sent);
        $this->assertStringContainsString('2️⃣ **A320** Airbus A320 — 40 flights · 61h 05m', $sent);

        $this->assertStringContainsString('⏱️ Longest time aloft: **4h 10m** on QFA1 YSSY → YPPH by Joshua M - 1342084', $sent);
        $this->assertStringContainsString('🏢 Most flown airline: **QFA** — 61 flights by 19 pilots', $sent);
        $this->assertStringContainsString('🧭 Most airports visited: **1796796** — 8 airports', $sent);
        $this->assertStringContainsString('🌐 **96,420 nm** flown in **23 aircraft types** between **41 airports**', $sent);
        // Nothing about passengers, though OzPAX sends their figures
        $this->assertStringNotContainsString('PAX', $sent);
        $this->assertStringNotContainsString('passenger', strtolower($sent));
        $this->assertStringNotContainsString('Mia Kowalski', $sent);
        $this->assertStringNotContainsString('Hidden', $sent);
        $this->assertStringNotContainsString('<@', $sent);
        $this->assertLessThanOrEqual(2000, mb_strlen($sent));
    }

    public function test_four_of_each_become_three_when_long_names_would_not_fit(): void
    {
        $week = self::week();
        foreach (['major_airports', 'regional_airports'] as $list) {
            foreach ($week[$list] as $i => $airport) {
                $week[$list][$i]['name'] = $airport['name'].' International Airport and Regional Aerodrome Terminal';
            }
        }
        Http::fake([
            'ozpax.test/*' => Http::response($week),
            'discord.test/api/channels/stats-1/messages' => Http::response(['id' => 'm-1']),
        ]);

        $this->artisan('discord:pilot-roundup')->assertSuccessful();

        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->first(fn (Request $request) => str_ends_with($request->url(), '/channels/stats-1/messages'))['content'];
        $this->assertLessThanOrEqual(2000, mb_strlen($sent));
        $this->assertStringContainsString('3️⃣', $sent);
        $this->assertStringNotContainsString('4️⃣', $sent);
    }

    public function test_a_quiet_week_says_so(): void
    {
        $message = PilotRoundup::message(['network' => 'VATPAC', 'total' => ['flights' => 0]], [],
            CarbonImmutable::parse('2026-12-06 18:00', 'Australia/Sydney'), CarbonImmutable::parse('2026-12-13 18:00', 'Australia/Sydney'));

        $this->assertStringEndsWith('No flights recorded in VATPAC this week.', $message);
    }

    public function test_it_can_go_to_someone_by_direct_message_instead(): void
    {
        Http::fake([
            'ozpax.test/*' => Http::response(self::week()),
            'discord.test/api/users/@me/channels' => Http::response(['id' => 'dm-1']),
            'discord.test/api/channels/dm-1/messages' => Http::response(['id' => 'm-1']),
        ]);

        $this->artisan('discord:pilot-roundup', ['--user' => ['42']])->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/users/@me/channels') && $request['recipient_id'] === '42');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/channels/dm-1/messages'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/channels/stats-1/'));
    }

    public function test_a_dry_run_sends_nothing(): void
    {
        Http::fake(['ozpax.test/*' => Http::response(self::week())]);

        $this->artisan('discord:pilot-roundup', ['--dry-run' => true])
            ->expectsOutputToContain('Pilot Weekly Roundup')
            ->assertSuccessful();

        Http::assertSentCount(1);
    }

    public function test_it_fails_without_the_ozpax_key(): void
    {
        config(['discord.pilot_roundup.token' => null]);
        Http::fake();

        $this->artisan('discord:pilot-roundup')->assertFailed();

        Http::assertNothingSent();
    }

    /** A week as OzPAX's /api/v1/roundup gives it. */
    public static function week(): array
    {
        $flight = fn (int $cid, string $callsign, string $dep, string $arr, array $more) => compact('cid', 'callsign', 'dep', 'arr') + $more;

        return [
            'network' => 'VATPAC',
            'total' => [
                'flights' => 214, 'pilots' => 63, 'passengers' => 4812, 'unique_passengers' => 3390, 'delivered' => 3050,
                'connecting' => 1762, 'minutes' => 19120, 'distance_nm' => 96420, 'full_flights' => 17, 'generated' => 5120,
                'airports' => 41, 'aircraft_types' => 23, 'average_minutes' => 89,
            ],
            'types' => [
                'domestic' => ['flights' => 190, 'minutes' => 16810],
                'inbound' => ['flights' => 12, 'minutes' => 1200],
                'outbound' => ['flights' => 12, 'minutes' => 1110],
            ],
            'most_flights' => [
                ['cid' => 1342084, 'flights' => 9, 'minutes' => 820, 'passengers' => 612],
                ['cid' => 1796796, 'flights' => 6, 'minutes' => 700, 'passengers' => 440],
                ['cid' => 1810001, 'flights' => 4, 'minutes' => 655, 'passengers' => 397],
                ['cid' => 1000001, 'flights' => 2, 'minutes' => 140, 'passengers' => 120],
            ],
            'longest_flights' => [
                $flight(1342084, 'QFA1', 'YSSY', 'YPPH', ['distance_nm' => 1772, 'minutes' => 250]),
                $flight(1810001, 'ANZ104', 'YSSY', 'NZAA', ['distance_nm' => 1165, 'minutes' => 175]),
            ],
            'longest_time' => [
                $flight(1342084, 'QFA1', 'YSSY', 'YPPH', ['minutes' => 250, 'distance_nm' => 1772]),
            ],
            'top_routes' => [
                ['dep' => 'YSSY', 'arr' => 'YMML', 'flights' => 22, 'pilots' => 14, 'distance_nm' => 383, 'passengers' => 2910],
                ['dep' => 'YMML', 'arr' => 'YSSY', 'flights' => 19, 'pilots' => 12, 'distance_nm' => 383, 'passengers' => 2402],
                ['dep' => 'YBBN', 'arr' => 'YSSY', 'flights' => 12, 'pilots' => 9, 'distance_nm' => 405, 'passengers' => 1230],
            ],
            'top_airports' => [
                ['icao' => 'YSSY', 'name' => 'Sydney', 'movements' => 131, 'departures' => 64, 'arrivals' => 67, 'passengers' => 8200],
                ['icao' => 'YMML', 'name' => 'Melbourne', 'movements' => 88, 'departures' => 45, 'arrivals' => 43, 'passengers' => 5100],
                ['icao' => 'YBBN', 'name' => 'Brisbane', 'movements' => 52, 'departures' => 27, 'arrivals' => 25, 'passengers' => 2400],
            ],
            'top_aircraft' => [
                ['type' => 'B738', 'name' => 'Boeing 737-800', 'flights' => 71, 'pilots' => 30, 'minutes' => 5900, 'passengers' => 2900],
                ['type' => 'A320', 'name' => 'Airbus A320', 'flights' => 40, 'pilots' => 18, 'minutes' => 3665, 'passengers' => 1500],
                ['type' => 'DH8D', 'name' => 'Dash 8 Q400', 'flights' => 18, 'pilots' => 7, 'minutes' => 1210, 'passengers' => 400],
                ['type' => 'E190', 'name' => 'Embraer E190', 'flights' => 11, 'pilots' => 5, 'minutes' => 840, 'passengers' => 300],
                ['type' => 'C172', 'name' => 'Cessna 172', 'flights' => 9, 'pilots' => 6, 'minutes' => 400, 'passengers' => 0],
            ],
            'major_airports' => [
                ['icao' => 'YSSY', 'name' => 'Sydney', 'movements' => 131, 'departures' => 64, 'arrivals' => 67],
                ['icao' => 'YMML', 'name' => 'Melbourne', 'movements' => 88, 'departures' => 45, 'arrivals' => 43],
                ['icao' => 'YBBN', 'name' => 'Brisbane', 'movements' => 52, 'departures' => 27, 'arrivals' => 25],
                ['icao' => 'YPPH', 'name' => 'Perth', 'movements' => 40, 'departures' => 21, 'arrivals' => 19],
                ['icao' => 'YPAD', 'name' => 'Adelaide', 'movements' => 33, 'departures' => 16, 'arrivals' => 17],
            ],
            'regional_airports' => [
                ['icao' => 'YSCB', 'name' => 'Canberra', 'movements' => 30, 'departures' => 15, 'arrivals' => 15],
                ['icao' => 'YBCG', 'name' => 'Gold Coast', 'movements' => 24, 'departures' => 12, 'arrivals' => 12],
                ['icao' => 'YMHB', 'name' => 'Hobart', 'movements' => 14, 'departures' => 7, 'arrivals' => 7],
                ['icao' => 'YBTL', 'name' => 'Townsville', 'movements' => 8, 'departures' => 4, 'arrivals' => 4],
            ],
            'top_route_pairs' => [
                ['a' => 'YMML', 'b' => 'YSSY', 'flights' => 41, 'a_to_b' => 22, 'b_to_a' => 19, 'pilots' => 26, 'distance_nm' => 383],
                ['a' => 'YBBN', 'b' => 'YSSY', 'flights' => 21, 'a_to_b' => 12, 'b_to_a' => 9, 'pilots' => 15, 'distance_nm' => 405],
                ['a' => 'YSCB', 'b' => 'YSSY', 'flights' => 12, 'a_to_b' => 6, 'b_to_a' => 6, 'pilots' => 8, 'distance_nm' => 127],
                ['a' => 'YMML', 'b' => 'YPAD', 'flights' => 9, 'a_to_b' => 5, 'b_to_a' => 4, 'pilots' => 7, 'distance_nm' => 347],
            ],
            'top_airlines' => [['code' => 'QFA', 'flights' => 61, 'pilots' => 19], ['code' => 'VOZ', 'flights' => 44, 'pilots' => 15]],
            'most_airports' => ['cid' => 1796796, 'airports' => 8, 'flights' => 6],
            'busiest_day' => ['date' => '2026-12-12', 'flights' => 48, 'pilots' => 30, 'passengers' => 1102],
            'frequent_flyer' => ['name' => 'Mia Kowalski', 'legs' => 5, 'route' => ['YBBN', 'YSSY', 'YMML', 'YSSY', 'YPPH', 'YBAS'], 'distance_nm' => 3900],
            'epic_journey' => ['name' => "Liam O'Brien", 'legs' => 4, 'route' => ['YPAD', 'YMML', 'YSSY', 'NZCH', 'NZQN'], 'distance_nm' => 2240, 'hours' => 52],
        ];
    }
}
