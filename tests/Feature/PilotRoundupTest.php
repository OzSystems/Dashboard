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
            'discord.pilot_roundup' => [
                'api_url' => 'https://ozpax.test',
                'token' => 'pax_key',
                'recipients' => ['200426385863344129'],
            ],
        ]);
    }

    public function test_the_week_is_sent_to_each_recipient_by_direct_message(): void
    {
        $member = User::factory()->create(['id' => 1342084, 'fname' => 'Joshua', 'lname' => 'Micallef'])->refresh();
        $member->userPreferences->update(['name_format' => 2]);
        $private = User::factory()->create(['id' => 1796796, 'fname' => 'Hidden', 'lname' => 'Person'])->refresh();
        $private->userPreferences->update(['name_format' => 0]);
        Http::fake([
            'ozpax.test/*' => Http::response(self::week()),
            'discord.test/api/users/@me/channels' => Http::response(['id' => 'dm-1']),
            'discord.test/api/channels/dm-1/messages' => Http::response(['id' => 'm-1']),
        ]);

        $this->artisan('discord:pilot-roundup', ['--to' => '2026-12-13 18:00'])->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://ozpax.test/api/v1/roundup?')
            && $request['from'] === '2026-12-06T07:00:00Z' && $request['to'] === '2026-12-13T07:00:00Z'
            && $request->hasHeader('Authorization', 'Bearer pax_key'));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.test/api/users/@me/channels'
            && $request['recipient_id'] === '200426385863344129');
        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->first(fn (Request $request) => str_ends_with($request->url(), '/channels/dm-1/messages'))['content'];

        // Opens as the ATC roundup does: the week in three lines
        $this->assertStringStartsWith("```markdown\n## ✈️ Pilot Weekly Roundup\n-# Sun 6 – Sun 13 December 2026 · VATPAC\n\n"
            ."**318h 40m** in the air across **214 flights** by **63 pilots**\n"
            ."Average flight **1h 29m** · Busiest day **Sat 12 Dec** (48 flights)\n"
            ."Domestic **280h 10m** · Inbound **20h 00m** · Outbound **18h 30m**\n\n### 🏆 Most flights\n", $sent);
        // Then the lists, in this order
        $order = array_map(fn ($title) => mb_strpos($sent, $title), ['### 🏆 Most flights', '### 📍 Busiest airports', '### 🗺️ Busiest routes', '### 🛩️ Most flown aircraft', '### ✨ Highlights']);
        $this->assertNotContains(false, $order);
        $this->assertSame($order, collect($order)->sort()->values()->all());
        $this->assertStringNotContainsString('### 🛫 Longest flights', $sent);
        $this->assertStringEndsWith("\n```", $sent);
        // Named as the member chose, or by CID alone; never tagged.
        $this->assertStringContainsString("### 🏆 Most flights\n1️⃣ **Joshua M - 1342084** — 9 flights · 13h 40m", $sent);
        $this->assertStringContainsString('2️⃣ **1796796** — 6 flights · 11h 40m', $sent);
        $this->assertStringContainsString('🛫 Longest flight: **1,772 nm** on QFA1 YSSY → YPPH by Joshua M - 1342084', $sent);
        $this->assertStringContainsString("### 🗺️ Busiest routes\n1️⃣ **YSSY → YMML** — 22 flights · 14 pilots", $sent);
        $this->assertStringContainsString("### 🛩️ Most flown aircraft\n1️⃣ **B738** Boeing 737-800 — 71 flights · 98h 20m", $sent);
        $this->assertStringContainsString('2️⃣ **A320** Airbus A320 — 40 flights · 61h 05m', $sent);
        $this->assertStringContainsString("### 📍 Busiest airports\n1️⃣ **YSSY** Sydney — 131 movements (64 dep · 67 arr)", $sent);

        $this->assertStringContainsString('⏱️ Longest time aloft: **4h 10m** on QFA1 YSSY → YPPH by Joshua M - 1342084', $sent);
        $this->assertStringContainsString('🏢 Most flown airline: **QFA** — 61 flights by 19 pilots', $sent);
        $this->assertStringContainsString('🧭 Most airports visited: **1796796** — 8 airports', $sent);
        $this->assertStringContainsString('🌐 **96,420 nm** flown in **23 aircraft types** between **41 airports**', $sent);
        // Nothing about passengers, though OzPAX sends their figures
        $this->assertStringNotContainsString('PAX', $sent);
        $this->assertStringNotContainsString('passenger', strtolower($sent));
        $this->assertStringNotContainsString('Mia Kowalski', $sent);
        $this->assertStringNotContainsString('4️⃣', $sent);
        $this->assertStringNotContainsString('Hidden', $sent);
        $this->assertStringNotContainsString('<@', $sent);
        $this->assertLessThanOrEqual(2000, mb_strlen($sent));
    }

    public function test_a_quiet_week_says_so(): void
    {
        $message = PilotRoundup::message(['network' => 'VATPAC', 'total' => ['flights' => 0]], [],
            CarbonImmutable::parse('2026-12-06 18:00', 'Australia/Sydney'), CarbonImmutable::parse('2026-12-13 18:00', 'Australia/Sydney'));

        $this->assertStringEndsWith('No flights recorded in VATPAC this week.', $message);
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
            ],
            'top_airlines' => [['code' => 'QFA', 'flights' => 61, 'pilots' => 19], ['code' => 'VOZ', 'flights' => 44, 'pilots' => 15]],
            'most_airports' => ['cid' => 1796796, 'airports' => 8, 'flights' => 6],
            'busiest_day' => ['date' => '2026-12-12', 'flights' => 48, 'pilots' => 30, 'passengers' => 1102],
            'frequent_flyer' => ['name' => 'Mia Kowalski', 'legs' => 5, 'route' => ['YBBN', 'YSSY', 'YMML', 'YSSY', 'YPPH', 'YBAS'], 'distance_nm' => 3900],
            'epic_journey' => ['name' => "Liam O'Brien", 'legs' => 4, 'route' => ['YPAD', 'YMML', 'YSSY', 'NZCH', 'NZQN'], 'distance_nm' => 2240, 'hours' => 52],
        ];
    }
}
