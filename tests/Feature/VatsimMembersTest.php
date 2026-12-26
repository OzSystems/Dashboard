<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class VatsimMembersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
    }

    /** What the API sends for a member. */
    private function member(int $cid, array $changes = []): array
    {
        return $changes + [
            'id' => $cid, 'rating' => 5, 'pilotrating' => 3, 'militaryrating' => 0, 'susp_date' => null,
            'reg_date' => '2015-11-23T08:50:21Z', 'region_id' => 'APAC', 'division_id' => 'PAC', 'subdivision_id' => null,
            'lastratingchange' => '2022-10-22T02:02:19Z',
        ];
    }

    public function test_every_active_account_is_updated_seven_seconds_apart(): void
    {
        $this->travelTo('2026-12-20 10:00:00', function () {
            User::factory()->create(['id' => 1000001]);
            User::factory()->create(['id' => 1000002]);
            User::factory()->create(['id' => 1000003, 'deleted' => true]);
            User::factory()->create(['id' => 1]); // a system user
        });
        Http::fake([
            'api.vatsim.net/v2/members/1000001' => Http::response($this->member(1000001)),
            'api.vatsim.net/v2/members/1000002' => Http::response($this->member(1000002, ['rating' => -1, 'subdivision_id' => 'AUS'])),
        ]);

        $this->artisan('vatsim:update-members')->assertSuccessful();

        Http::assertSentCount(2);
        Sleep::assertSequence([Sleep::for(7)->seconds()]);
        $this->assertDatabaseHas('users', [
            'id' => 1000001, 'vatsim_rating' => 5, 'vatsim_pilot_rating' => 3, 'vatsim_military_rating' => 0, 'vatsim_region' => 'APAC',
            'vatsim_division' => 'PAC', 'vatsim_subdivision' => null, 'vatsim_registered_at' => '2015-11-23 08:50:21',
            'vatsim_rating_changed_at' => '2022-10-22 02:02:19', 'updated_at' => '2026-12-20 10:00:00',
        ]);
        $this->assertDatabaseHas('users', ['id' => 1000002, 'vatsim_rating' => -1, 'vatsim_subdivision' => 'AUS']);
        $this->assertDatabaseHas('users', ['id' => 1000003, 'vatsim_checked_at' => null]);
    }

    public function test_a_failure_or_a_missing_member_keeps_what_we_had_and_does_not_stop_the_others(): void
    {
        foreach ([1000001, 1000002, 1000003] as $cid) {
            User::factory()->create(['id' => $cid])->forceFill(['vatsim_rating' => 2])->save();
        }
        Http::fake([
            'api.vatsim.net/v2/members/1000001' => Http::response('', 500),
            'api.vatsim.net/v2/members/1000002' => Http::response(['detail' => 'Not found'], 404),
            'api.vatsim.net/v2/members/1000003' => Http::response($this->member(1000003)),
        ]);

        $this->artisan('vatsim:update-members')->assertFailed();

        $this->assertDatabaseHas('users', ['id' => 1000001, 'vatsim_rating' => 2, 'vatsim_checked_at' => null]); // first again next time
        $this->assertSame(2, User::find(1000002)->vatsim_rating);
        $this->assertNotNull(User::find(1000002)->vatsim_checked_at);
        $this->assertSame(5, User::find(1000003)->vatsim_rating);
    }

    public function test_a_member_vatsim_fails_on_is_tried_again_after_the_others(): void
    {
        User::factory()->create(['id' => 1000001]);
        User::factory()->create(['id' => 1000002]);
        Http::fake([
            'api.vatsim.net/v2/members/1000001' => Http::sequence()->pushStatus(500)->pushStatus(500)->push($this->member(1000001, ['subdivision_id' => ' '])),
            'api.vatsim.net/v2/members/1000002' => Http::response($this->member(1000002)),
        ]);

        $this->artisan('vatsim:update-members')->expectsOutputToContain('2 found, 0 not on VATSIM, 0 failed, of 2.')->assertSuccessful();

        Http::assertSentCount(4);
        Sleep::assertSequence([Sleep::for(7)->seconds(), Sleep::for(7)->seconds(), Sleep::for(7)->seconds()]);
        $this->assertDatabaseHas('users', ['id' => 1000001, 'vatsim_rating' => 5, 'vatsim_subdivision' => null]);
    }

    public function test_it_waits_a_minute_when_asked_to_slow_down(): void
    {
        User::factory()->create(['id' => 1000001]);
        Http::fakeSequence('api.vatsim.net/*')->pushStatus(429)->push($this->member(1000001));

        $this->artisan('vatsim:update-members')->assertSuccessful();

        Sleep::assertSequence([Sleep::for(60)->seconds()]);
        $this->assertSame(5, User::find(1000001)->vatsim_rating);
    }

    public function test_it_gives_up_when_vatsim_is_down(): void
    {
        User::factory()->count(8)->create();
        Http::fake(['api.vatsim.net/*' => Http::response('', 503)]);

        $this->artisan('vatsim:update-members')->assertFailed();

        Http::assertSentCount(5);
    }

    public function test_one_member_can_be_updated_or_only_looked_at(): void
    {
        User::factory()->create(['id' => 1000001]);
        User::factory()->create(['id' => 1000002]);
        Http::fake(['api.vatsim.net/v2/members/1000001' => Http::response($this->member(1000001))]);

        $this->artisan('vatsim:update-members 1000001 --dry-run')->expectsOutputToContain('"division_id":"PAC"')->assertSuccessful();
        $this->assertDatabaseHas('users', ['id' => 1000001, 'vatsim_rating' => null]);

        $this->artisan('vatsim:update-members 1000001')->assertSuccessful();
        $this->assertDatabaseHas('users', ['id' => 1000001, 'vatsim_rating' => 5]);

        $this->artisan('vatsim:update-members 999')->expectsOutputToContain('no active account')->assertFailed();
    }

    public function test_the_profile_shows_the_details_and_that_they_are_from_vatsim(): void
    {
        $user = User::factory()->create(['id' => 1000001]);
        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Not received from VATSIM yet.');

        Http::fake(['api.vatsim.net/*' => Http::response($this->member(1000001, ['rating' => 11, 'militaryrating' => 15]))]);
        $this->artisan('vatsim:update-members')->assertSuccessful();

        $this->actingAs($user->fresh())->get('/profile')->assertOk()->assertSee('These details come from VATSIM')
            ->assertSee('badge-rating-staff')->assertSee('badge-rating-pilot')->assertSee('badge-rating-military')
            ->assertSee('SUP (Supervisor)')->assertSee('IR (Instrument Rating)')->assertSee('M4 (Military Mission Ready Pilot)')
            ->assertSee('22 Oct 2022')->assertSee('APAC')->assertSee('PAC')->assertSee('23 Nov 2015');
    }

    public function test_every_rating_with_a_discord_role_is_a_real_one(): void
    {
        foreach (['vatsim_rating' => 'ratings', 'vatsim_pilot_rating' => 'pilot_ratings', 'vatsim_military_rating' => 'military_ratings'] as $column => $names) {
            $this->assertSame([], array_diff(array_keys(config("discord.sync.rating_roles.{$column}")), array_keys(config("vatsim.{$names}"))));
        }
    }

    public function test_it_runs_once_a_day_in_the_background(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())->sole(fn ($event) => str_contains((string) $event->command, 'vatsim:update-members'));

        $this->assertSame('25 16 * * *', $event->expression);
        $this->assertTrue($event->runInBackground);
    }
}
