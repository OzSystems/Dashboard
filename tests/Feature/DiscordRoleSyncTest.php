<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Laravel\Passport\Passport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DiscordRoleSyncTest extends TestCase
{
    use RefreshDatabase;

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
                'news_roles' => ['news_general' => '701', 'news_notifications' => '702', 'ozbays_updates' => '703'],
                'unlinked_role' => '800',
                'excluded_ids' => ['999'],
            ],
        ]);
        Role::findByName('VATSIM Member')->update(['discord_role_id' => '501']);
        Role::findByName('Developer')->update(['discord_role_id' => '502']);
    }

    public function test_a_linked_member_gets_their_roles_and_nickname(): void
    {
        $user = $this->linked('111');
        $user->assignRole('Developer', Role::create(['name' => 'Custom', 'discord_role_id' => '503']));
        $user->userPreferences->update(['ozbays_updates' => 0]);
        $this->guild([$this->member('111', ['800', '703', 'unmanaged'])]);

        $this->artisan('discord:sync-roles')->assertSuccessful();

        $patch = $this->patches()->sole();
        $this->assertStringEndsWith('/guilds/guild/members/111', $patch->url());
        $this->assertEqualsCanonicalizing(['unmanaged', '501', '502', '503', '701', '702'], $patch['roles']);
        $this->assertSame($user->fullName('FLC'), $patch['nick']);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request['content'], '1/1 members updated'));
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

        $patches = $this->patches()->keyBy(fn (Request $request) => basename($request->url()));
        $this->assertEqualsCanonicalizing(['501', '701', '702', '703', '601', '602'], $patches['111']['roles']);
        $this->assertEqualsCanonicalizing(['501', '701', '702', '703'], $patches['222']['roles']);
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

        $patch = $this->patches()->sole();
        $this->assertEqualsCanonicalizing(['unmanaged', '800'], $patch['roles']);
        $this->assertSame('user222', $patch['nick']);
    }

    public function test_it_stops_before_changing_anything_when_accounts_look_to_be_missing(): void
    {
        $this->guild([$this->member('1'), $this->member('2'), $this->member('3')]);

        $this->artisan('discord:sync-roles')->assertFailed();

        $this->assertCount(0, $this->patches());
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

        $this->artisan('discord:sync-roles', ['--dry-run' => true])->assertSuccessful();

        $this->assertCount(0, $this->patches());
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
        $this->assertEqualsCanonicalizing(['unmanaged', '800', '850'], $this->patches()->sole()['roles']);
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

        $patches = $this->patches()->keyBy(fn (Request $request) => basename($request->url()));
        $this->assertContains('850', $patches['111']['roles']);
        $this->assertNotContains('850', $patches['222']['roles']);
        $this->assertEqualsCanonicalizing(['800', '850'], $patches['333']['roles']);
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

    private function keptSignIn(User $user, int $expiresIn = 259200): User
    {
        $user->rememberDiscordAuthorization(['access_token' => "access{$user->discord_user_id}", 'refresh_token' => 'refresh', 'expires_in' => $expiresIn]);
        $user->save();

        return $user;
    }

    /** @param array<string, callable> $routes 'METHOD /path' => fn () => response; everything else as guild() */
    private function discordWith(array $members, array $routes = []): void
    {
        Http::fake(function (Request $request) use ($members, $routes) {
            foreach ($routes as $route => $respond) {
                [$method, $path] = explode(' ', $route, 2);

                if ($request->method() === $method && str_contains($request->url(), $path)) {
                    return $respond();
                }
            }

            return $request->method() === 'GET' ? Http::response($members) : Http::response([]);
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
        Http::fake(fn (Request $request) => match (true) {
            $request->method() === 'GET' => Http::response($members),
            $failing !== null && str_ends_with($request->url(), "/members/{$failing}") => Http::response([], 403),
            default => Http::response([]),
        });
    }

    private function patches()
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'PATCH')->map(fn ($pair) => $pair[0]);
    }
}
