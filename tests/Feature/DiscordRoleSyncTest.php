<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Laravel\Passport\Passport;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DiscordRoleSyncTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, mixed>> who is in the server when a test starts */
    private array $members = [];

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Http::preventStrayRequests();
        config([
            'discord.api' => 'https://discord.test/api',
            'discord.guild_id' => 'guild',
            'discord.sync' => [
                'enabled' => true,
                'max_newly_unlinked' => 2,
                'log_channel' => 'logs',
                'news_roles' => ['news_general' => '701', 'ozserver_updates' => '702', 'ozbays_updates' => '703'],
                'unlinked_role' => '800',
                'excluded_ids' => ['999'],
            ],
        ]);
        Role::findByName('VATSIM Member')->update(['discord_role_ids' => ['501']]);
        Role::findByName('Developer')->update(['discord_role_ids' => ['502']]);
    }

    public function test_a_linked_member_gets_their_roles_and_nickname(): void
    {
        $user = $this->linked('111');
        $user->assignRole('Developer', Role::create(['name' => 'Custom', 'discord_role_ids' => ['503']]));
        $user->userPreferences->update(['ozbays_updates' => 0]);
        $this->guild([$this->member('111', ['800', '703', 'unmanaged'])]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $patch = $this->patches()->sole();
        $this->assertStringEndsWith('/guilds/guild/members/111', $patch->url());
        $this->assertSame(['nick' => $user->fullName('FLC')], $patch->data());
        $this->assertEqualsCanonicalizing(['unmanaged', '501', '502', '503', '701', '702'], $this->rolesAfter('111'));
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request['content'], '1/1 members updated'));
    }

    public function test_members_get_the_roles_of_their_vatsim_ratings_and_lose_the_old_ones(): void
    {
        config(['discord.sync.rating_roles' => ['vatsim_rating' => [3 => '602', 4 => '603', 5 => '604', 7 => '604'], 'vatsim_pilot_rating' => [1 => '631', 3 => '632'], 'vatsim_military_rating' => [1 => '651']]]);
        $this->linked('111')->forceFill(['vatsim_rating' => 4, 'vatsim_pilot_rating' => 3, 'vatsim_military_rating' => 1])->save(); // was an S2
        $this->linked('222')->forceFill(['vatsim_rating' => 7, 'vatsim_military_rating' => 0])->save(); // was a C1: the same role
        $this->linked('333')->forceFill(['vatsim_rating' => 1, 'vatsim_pilot_rating' => 0, 'vatsim_military_rating' => 0])->save();
        $this->linked('444'); // not asked about yet
        $this->guild([
            $this->member('111', ['501', '602', '631']), $this->member('222', ['501', '604']),
            $this->member('333', ['501', '602', '651']), $this->member('444', ['501']), $this->member('555', ['603']), // not linked
        ]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        foreach (['111' => ['603', '632', '651'], '222' => ['604'], '333' => [], '444' => [], '555' => []] as $id => $ratings) {
            $this->assertEqualsCanonicalizing($ratings, array_values(array_intersect($this->rolesAfter((string) $id), ['602', '603', '604', '631', '632', '651'])), "member {$id}");
        }
    }

    public function test_a_role_gives_all_its_discord_roles_and_a_shared_one_stays_while_any_role_gives_it(): void
    {
        Role::findByName('OzBays: PAC Maintainer')->update(['discord_role_ids' => ['510', '520']]);
        Role::findByName('OzBays: PAC Contributor')->update(['discord_role_ids' => ['511', '520']]);
        $this->linked('111')->assignRole('OzBays: PAC Contributor');
        $was = $this->linked('222')->assignRole('OzBays: PAC Maintainer'); // no longer a Contributor
        $this->linked('333'); // no longer either
        $this->guild([
            $this->member('111', ['501']),
            $this->member('222', ['501', '510', '511', '520'], $was->fullName('FLC')),
            $this->member('333', ['501', '511', '520']),
        ]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['501', '511', '520', '701', '702', '703'], $this->rolesAfter('111'));
        $this->assertEqualsCanonicalizing(['501', '510', '520', '701', '702', '703'], $this->rolesAfter('222'));
        $this->assertEqualsCanonicalizing(['501', '701', '702', '703'], $this->rolesAfter('333'));
    }

    public function test_discord_roles_are_right_with_a_config_cached_before_roles_had_their_own_model(): void
    {
        app(PermissionRegistrar::class)->setRoleClass(\Spatie\Permission\Models\Role::class);
        $this->linked('111')->assignRole('Developer');
        $this->guild([$this->member('111', ['501', '502'])]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['501', '502', '701', '702', '703'], $this->rolesAfter('111'));
    }

    public function test_members_get_the_discord_role_of_each_site_they_have_signed_in_to(): void
    {
        $ozbays = $this->site('ozbays', '601');
        $ozserver = $this->site('ozserver', '602');
        $this->site('ozpax', null);

        $both = $this->linked('111');
        $ozbays->recordSignIn($both);
        $ozserver->recordSignIn($both);
        $none = $this->linked('222'); // signed in nowhere: loses a site role given before
        $this->guild([$this->member('111', ['501', '701', '702', '703']), $this->member('222', ['501', '701', '702', '703', '602'], $none->fullName('FLC'))]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['501', '701', '702', '703', '601', '602'], $this->rolesAfter('111'));
        $this->assertEqualsCanonicalizing(['501', '701', '702', '703'], $this->rolesAfter('222'));
    }

    public function test_a_member_who_already_matches_is_left_alone(): void
    {
        $user = $this->linked('111');
        $this->guild([$this->member('111', ['701', '702', '703', '501', 'unmanaged'], $user->fullName('FLC'))]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertCount(0, $this->patches());
        Http::assertSentCount(1);
    }

    public function test_unlinked_members_lose_managed_roles_and_excluded_ids_are_skipped(): void
    {
        $this->guild([$this->member('222', ['501', 'unmanaged'], 'Old nick'), $this->member('999', ['501'])]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertSame('user222', $this->patches()->sole()['nick']);
        $this->assertEqualsCanonicalizing(['unmanaged', '800'], $this->rolesAfter('222'));
        $this->assertSame(['501'], $this->rolesAfter('999'));
    }

    public function test_it_stops_before_changing_anything_when_accounts_look_to_be_missing(): void
    {
        $this->guild([$this->member('1'), $this->member('2'), $this->member('3')]);

        $this->artisan('discord:sync-roles')->assertFailed();

        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public function test_members_already_marked_as_not_linked_do_not_count_towards_the_limit(): void
    {
        $this->guild(array_map(fn ($id) => $this->member((string) $id, ['800'], "user{$id}"), range(1, 5)));

        $this->artisan('discord:sync-roles')->assertSuccessful();
    }

    public function test_it_does_nothing_when_off(): void
    {
        config(['discord.sync.enabled' => false]);
        Http::fake();

        $this->artisan('discord:sync-roles')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_a_dry_run_changes_nothing_even_when_off(): void
    {
        config(['discord.sync.enabled' => false]);
        $this->guild([$this->member('222', ['501'])]);

        $user = User::factory()->create(['discord_user_id' => '222']);

        $this->artisan('discord:sync-roles', ['--dry-run' => true])->assertSuccessful();

        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
        $this->assertFalse($user->fresh()->discord_member);
    }

    public function test_one_failure_does_not_stop_the_rest(): void
    {
        $this->linked('111');
        $this->linked('222');
        $this->guild([$this->member('111'), $this->member('222')], failing: '111');

        $this->artisan('discord:sync-roles')->assertFailed();

        $this->assertCount(2, $this->patches());
    }

    public function test_guilds_over_a_thousand_members_are_read_in_full(): void
    {
        config(['discord.sync.max_newly_unlinked' => 5000]);
        $first = array_map(fn ($id) => $this->member((string) $id, ['800'], "user{$id}"), range(1, 1000));
        $this->linked('1001');
        Http::fake(function (Request $request) use ($first) {
            if ($request->method() !== 'GET') {
                return Http::response([]);
            }

            return Http::response(str_contains($request->url(), 'after=1000') ? [$this->member('1001')] : $first);
        });

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertStringEndsWith('/members/1001', $this->patches()->sole()->url());
    }

    public function test_a_member_who_takes_ozsystems_off_discord_is_unlinked_given_only_the_not_linked_roles_and_told_by_dm(): void
    {
        config(['discord.sync.relink_role' => '850']);
        $user = $this->keptSignIn($this->linked('111'));
        $this->discordWith([$this->member('111', ['501', '701', 'unmanaged'])], [
            'GET /oauth2/@me' => fn () => Http::response(['message' => '401: Unauthorized'], 401),
            'POST /oauth2/token' => fn () => Http::response(['error' => 'invalid_grant'], 400),
            'POST /users/@me/channels' => fn () => Http::response(['id' => 'dm1']),
        ]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $user->refresh();
        $this->assertNull($user->discord_user_id);
        $this->assertNull($user->discord_refresh_token);
        $this->assertFalse($user->discord_member);
        $this->assertEqualsCanonicalizing(['unmanaged', '800', '850'], $this->rolesAfter('111'));
        $dm = $this->posts('/channels/dm1/messages')->sole();
        $this->assertStringContainsString('restricted', $dm['content']);
        $this->assertStringContainsString(route('profile.discord.refresh'), $dm['content']);
    }

    public function test_a_member_with_dms_closed_is_told_in_the_not_linked_channel_with_only_them_pinged(): void
    {
        config(['discord.sync.unlinked_channel' => '900']);
        $this->keptSignIn($this->linked('111'));
        $this->discordWith([$this->member('111', ['501'])], [
            'GET /oauth2/@me' => fn () => Http::response([], 401),
            'POST /oauth2/token' => fn () => Http::response(['error' => 'invalid_grant'], 400),
            'POST /users/@me/channels' => fn () => Http::response(['id' => 'dm1']),
            'POST /channels/dm1/messages' => fn () => Http::response(['code' => 50007, 'message' => 'Cannot send messages to this user'], 403),
        ]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $post = $this->posts('/channels/900/messages')->sole();
        $this->assertStringStartsWith('<@111> ', $post['content']);
        $this->assertSame(['parse' => [], 'users' => ['111']], $post['allowed_mentions']);
    }

    public function test_a_member_is_left_alone_when_discord_cannot_say_whether_their_sign_in_still_works(): void
    {
        $user = $this->keptSignIn($this->linked('111'));
        $this->discordWith([$this->member('111', ['501', '701', '702', '703'], $user->fullName('FLC'))], [
            'GET /oauth2/@me' => fn () => Http::response([], 500),
        ]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertSame('111', $user->fresh()->discord_user_id);
        $this->assertCount(0, $this->patches());
        $this->assertCount(0, $this->posts('/users/@me/channels'));
    }

    public function test_the_relink_role_goes_to_members_not_linked_and_to_those_whose_sign_in_is_not_kept(): void
    {
        config(['discord.sync.relink_role' => '850']);
        $this->linked('111'); // linked before sign-ins were kept
        $this->keptSignIn($this->linked('222'));
        $this->discordWith([$this->member('111'), $this->member('222'), $this->member('333')], [
            'GET /oauth2/@me' => fn () => Http::response(['user' => ['id' => '222']]),
        ]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertContains('850', $this->rolesAfter('111'));
        $this->assertNotContains('850', $this->rolesAfter('222'));
        $this->assertEqualsCanonicalizing(['800', '850'], $this->rolesAfter('333'));
        $this->assertCount(0, $this->posts('/users/@me/channels')); // 333 has only just joined: nothing to tell them
    }

    public function test_a_sign_in_about_to_run_out_is_renewed_and_kept(): void
    {
        $user = $this->keptSignIn($this->linked('111'), expiresIn: 3600);
        $this->discordWith([$this->member('111', ['501', '701', '702', '703'], $user->fullName('FLC'))], [
            'POST /oauth2/token' => fn () => Http::response(['access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'expires_in' => 604800]),
        ]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $user->refresh();
        $this->assertSame('new-refresh', $user->discord_refresh_token);
        $this->assertTrue($user->discord_token_expires_at->isAfter(now()->addDays(6)));
    }

    public function test_a_dry_run_does_not_check_sign_ins(): void
    {
        $user = $this->keptSignIn($this->linked('111'));
        $this->discordWith([$this->member('111')]);

        $this->artisan('discord:sync-roles', ['--dry-run' => true])->assertSuccessful();

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/oauth2/'));
        $this->assertSame('111', $user->fresh()->discord_user_id);
    }

    public function test_an_updates_choice_gives_its_role_once_that_is_set(): void
    {
        config(['discord.sync.news_roles' => ['ozpax_updates' => '704', 'ozserver_updates' => '']]);
        $this->linked('111');
        $this->linked('222')->userPreferences->update(['ozpax_updates' => 0]);
        $this->guild([$this->member('111', ['501']), $this->member('222', ['501', '704'])]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['501', '704'], $this->rolesAfter('111'));
        $this->assertSame(['501'], $this->rolesAfter('222'));
    }

    public function test_a_nickname_discord_refuses_does_not_lose_the_member_their_roles(): void
    {
        $this->linked('111')->assignRole('Developer');
        $this->discordWith([$this->member('111', ['501'])], [
            'PATCH /members/111' => fn () => Http::response(['message' => 'Missing Permissions'], 403),
        ]);

        $this->artisan('discord:sync-roles')->assertFailed();

        $this->assertEqualsCanonicalizing(['501', '502', '701', '702', '703'], $this->rolesAfter('111'));
    }

    public function test_a_role_discord_refuses_does_not_lose_the_member_the_others(): void
    {
        $this->linked('111')->assignRole('Developer');
        $this->discordWith([$this->member('111')], [
            'PUT /roles/502' => fn () => Http::response(['message' => 'Unknown Role'], 404),
        ]);

        $this->artisan('discord:sync-roles')->assertFailed();

        $this->assertEqualsCanonicalizing(['501', '701', '702', '703'], $this->rolesAfter('111'));
        $this->assertCount(1, $this->patches());
    }

    public function test_it_saves_who_is_in_the_server_however_they_joined(): void
    {
        $in = $this->linked('111');
        $owner = $this->linked('999'); // never changed in Discord, but still in the server
        $left = $this->linked('222');
        $left->update(['discord_member' => true]);
        $this->guild([$this->member('111'), $this->member('999')]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertTrue($in->fresh()->discord_member);
        $this->assertTrue($owner->fresh()->discord_member);
        $this->assertFalse($left->fresh()->discord_member);
        $this->actingAs($in->fresh())->get('/profile')->assertSee('In the Discord server')->assertDontSee('Join the server');
        $this->actingAs($left->fresh())->get('/profile')->assertSee('Join the server');
    }

    public function test_a_member_who_relinks_while_a_run_is_checking_them_stays_linked(): void
    {
        $user = $this->keptSignIn($this->linked('111'));
        $this->discordWith([$this->member('111', ['501'])], [
            'GET /oauth2/@me' => fn () => Http::response([], 401),
            'POST /oauth2/token' => function () use ($user) {
                $relinked = $user->fresh();
                $relinked->rememberDiscordAuthorization(['access_token' => 'new', 'refresh_token' => 'new', 'expires_in' => 604800]);
                $relinked->save();

                return Http::response(['error' => 'invalid_grant'], 400);
            },
        ]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertSame('111', $user->fresh()->discord_user_id);
        $this->assertSame('new', $user->fresh()->discord_refresh_token);
        $this->assertNotContains('800', $this->rolesAfter('111'));
    }

    public function test_it_waits_and_tries_again_when_discord_says_to_slow_down(): void
    {
        $this->linked('111');
        $refused = false;
        $this->discordWith([$this->member('111', ['701', '702', '703'])], [
            'PUT /roles/501' => function () use (&$refused) {
                [$first, $refused] = [! $refused, true];

                return $first ? Http::response(['retry_after' => 0.5], 429) : Http::response(null, 204);
            },
        ]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $this->assertContains('501', $this->rolesAfter('111'));
    }

    public function test_giving_or_taking_a_role_on_the_website_updates_discord_straight_away(): void
    {
        $user = $this->linked('111');
        $this->guild([$this->member('111', ['501', '701', '702', '703'], $user->fullName('FLC'))]);
        $developer = Role::findByName('Developer');

        $this->actingAs(User::factory()->create()->assignRole('Lead Developer'));
        $this->post("/admin/users/{$user->id}/roles", ['role' => $developer->id])->assertSessionHas('success');

        $this->assertContains('502', $this->rolesAfter('111'));
    }

    private function keptSignIn(User $user, int $expiresIn = 259200): User
    {
        $user->rememberDiscordAuthorization(['access_token' => "access{$user->discord_user_id}", 'refresh_token' => 'refresh', 'expires_in' => $expiresIn]);
        $user->save();

        return $user;
    }

    /** @param array<string, callable> $routes 'METHOD /path' => fn () => response; everything else as guild() */
    private function discordWith(array $members, array $routes = []): void
    {
        $this->members = $members;
        Http::fake(function (Request $request) use ($members, $routes) {
            foreach ($routes as $route => $respond) {
                [$method, $path] = explode(' ', $route, 2);

                if ($request->method() === $method && str_contains($request->url(), $path)) {
                    return $respond();
                }
            }

            return $request->method() === 'GET' ? $this->read($request, $members) : Http::response([]);
        });
    }

    private function posts(string $path)
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), $path))->map(fn ($pair) => $pair[0]);
    }

    private function linked(string $discordId): User
    {
        return User::factory()->create(['discord_user_id' => $discordId])->refresh();
    }

    private function site(string $key, ?string $discordRoleId): Site
    {
        $client = Passport::client()->forceFill([
            'name' => $key, 'secret' => 'secret', 'redirect_uris' => ["https://{$key}.test/cb"],
            'grant_types' => ['authorization_code'], 'revoked' => false,
        ]);
        $client->save();

        return Site::create(['key' => $key, 'name' => $key, 'client_id' => $client->id, 'discord_role_id' => $discordRoleId]);
    }

    private function member(string $id, array $roles = [], ?string $nick = null): array
    {
        return ['user' => ['id' => $id, 'username' => "user{$id}"], 'roles' => $roles, 'nick' => $nick];
    }

    private function guild(array $members, ?string $failing = null): void
    {
        $this->members = $members;
        Http::fake(fn (Request $request) => match (true) {
            $request->method() === 'GET' => $this->read($request, $members),
            $failing !== null && str_ends_with($request->url(), "/members/{$failing}") => Http::response([], 403),
            default => Http::response([]),
        });
    }

    /** The whole member list, or one member of it. */
    private function read(Request $request, array $members)
    {
        if (! preg_match('#/members/(\d+)$#', $request->url(), $match)) {
            return Http::response($members);
        }

        $member = collect($members)->firstWhere('user.id', $match[1]);

        return $member ? Http::response($member) : Http::response(['message' => 'Unknown Member'], 404);
    }

    /** The Discord roles a member ends up with: those they started with, and each change Discord accepted. */
    private function rolesAfter(string $discordId): array
    {
        $roles = collect($this->members)->firstWhere('user.id', $discordId)['roles'];

        foreach (Http::recorded() as [$request, $response]) {
            if ($response->successful() && preg_match("#/members/{$discordId}/roles/(\w+)$#", $request->url(), $match)) {
                $roles = $request->method() === 'PUT' ? [...$roles, $match[1]] : array_diff($roles, [$match[1]]);
            }
        }

        return array_values(array_unique($roles));
    }

    private function patches()
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'PATCH')->map(fn ($pair) => $pair[0]);
    }
}
