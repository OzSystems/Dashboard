<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Once;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SiteSignInTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = 'https://ozbays.test/auth/callback';

    private static ?array $keys = null;

    private string $verifier;

    private string $secret;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$keys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048] + (is_file('C:/xampp/apache/conf/openssl.cnf') ? ['config' => 'C:/xampp/apache/conf/openssl.cnf'] : []));
            openssl_pkey_export($key, $private, null, is_file('C:/xampp/apache/conf/openssl.cnf') ? ['config' => 'C:/xampp/apache/conf/openssl.cnf'] : []);
            self::$keys = [$private, openssl_pkey_get_details($key)['key']];
        }

        config(['passport.private_key' => self::$keys[0], 'passport.public_key' => self::$keys[1], 'connect.endpoint' => 'https://connect.test']);

        $this->verifier = Str::random(64);
        [$this->site, $this->secret] = $this->makeSite('ozbays', self::CALLBACK, Site::MEMBERS_ALL);
    }

    public function test_a_signed_in_member_goes_straight_back_to_the_site_and_is_identified(): void
    {
        $user = User::factory()->create(['fname' => 'Jane', 'lname' => 'Secretname', 'email' => 'jane@example.com']);
        $user->assignRole('OzBays: PAC Maintainer');

        $response = $this->actingAs($user)->get($this->authorizeUrl());

        $this->assertStringStartsWith(self::CALLBACK.'?', $response->headers->get('Location'));
        $this->assertStringNotContainsString('Welcome to OzSystems', $response->getContent());
        $this->assertTrue($user->fresh()->needsWelcome()); // still to come, when they visit OzSystems itself
        $this->assertSame('the-state', $this->params($response)['state']);

        $token = $this->exchange($this->params($response)['code'])->assertOk()->json('access_token');
        $me = $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $me->assertJsonPath('account.cid', $user->id)
            ->assertJsonPath('account.name.full', "Jane S - {$user->id}")
            ->assertJsonPath('account.roles', ['OzBays: PAC Maintainer', 'VATSIM Member'])
            ->assertJsonPath('account.attributes', ['approve changes', 'listed as data team', 'review applications', 'update status', 'view data'])
            ->assertJsonPath('account.settings', ['hoppie_usage' => 1, 'news_general' => 1]);
        $this->assertNotNull($user->fresh()->last_seen);
        $this->assertStringNotContainsString('Secretname', $me->getContent());
        $this->assertStringNotContainsString('jane@example.com', $me->getContent());
        $this->assertTrue($this->site->signedInUsers()->whereKey($user->id)->exists());
    }

    public function test_the_first_sign_in_to_a_site_gives_its_discord_role_straight_away(): void
    {
        config(['discord.api' => 'https://discord.test/api', 'discord.guild_id' => 'guild', 'discord.sync.enabled' => true]);
        Http::fake(['discord.test/*' => Http::response([], 204)]);
        $this->site->update(['discord_role_id' => '12345678901234567']);
        $user = User::factory()->create(['discord_user_id' => '111', 'discord_member' => false]); // not known to be in the server yet

        $this->signInToSite($user);
        $this->signInToSite($user); // not the first any more

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && $request->url() === 'https://discord.test/api/guilds/guild/members/111/roles/12345678901234567');
    }

    public function test_no_discord_role_is_given_without_discord_a_site_role_or_the_sync(): void
    {
        config(['discord.api' => 'https://discord.test/api', 'discord.guild_id' => 'guild', 'discord.sync.enabled' => true]);
        Http::fake(['discord.test/*' => Http::response([], 204)]);

        $this->signInToSite(User::factory()->create(['discord_user_id' => '111', 'discord_member' => true])); // the site has no role
        $this->site->update(['discord_role_id' => '12345678901234567']);
        $this->signInToSite(User::factory()->create()); // no Discord
        config(['discord.sync.enabled' => false]);
        $this->signInToSite(User::factory()->create(['discord_user_id' => '333', 'discord_member' => true]));

        Http::assertNothingSent();
    }

    public function test_a_discord_failure_does_not_stop_a_sign_in(): void
    {
        config(['discord.api' => 'https://discord.test/api', 'discord.guild_id' => 'guild', 'discord.sync.enabled' => true]);
        Http::fake(['discord.test/*' => Http::response(['message' => 'Missing Permissions'], 403)]);
        $this->site->update(['discord_role_id' => '12345678901234567']);

        $this->signInToSite(User::factory()->create(['discord_user_id' => '111', 'discord_member' => true]))->assertOk();
    }

    public function test_only_lead_developers_set_a_sites_discord_role_and_it_must_be_unused(): void
    {
        Role::findByName('Developer')->update(['discord_role_ids' => ['22222222222222222']]);
        $fields = ['name' => 'Ozbays', 'members' => 'all', 'redirect_uris' => self::CALLBACK];

        $staff = User::factory()->create()->assignRole(Role::create(['name' => 'Staff'])->givePermissionTo('manage sites'));
        $this->actingAs($staff)->put("/admin/sites/{$this->site->id}", $fields + ['discord_role_id' => '11111111111111111'])->assertSessionHasNoErrors();
        $this->assertNull($this->site->fresh()->discord_role_id);

        $this->actingAs(User::factory()->create()->assignRole('Lead Developer'));
        $this->put("/admin/sites/{$this->site->id}", $fields + ['discord_role_id' => '22222222222222222'])->assertSessionHasErrors('discord_role_id');
        $this->put("/admin/sites/{$this->site->id}", $fields + ['discord_role_id' => 'abc'])->assertSessionHasErrors('discord_role_id');
        $this->put("/admin/sites/{$this->site->id}", $fields + ['discord_role_id' => '11111111111111111'])->assertSessionHasNoErrors();
        $this->assertSame('11111111111111111', $this->site->fresh()->discord_role_id);
        $this->get('/admin/sites')->assertSee('11111111111111111');

        // ...and a role can't then take it
        $this->put('/admin/roles/'.Role::findByName('Developer')->id, ['discord_role_ids' => '11111111111111111'])->assertSessionHasErrors('discord_role_ids.0');
    }

    public function test_someone_not_signed_in_is_sent_to_vatsim_and_then_automatically_on_to_the_site(): void
    {
        Http::fake([
            'connect.test/oauth/token' => Http::response(['access_token' => 'token']),
            'connect.test/api/user' => Http::response(['data' => ['cid' => 1234567, 'personal' => ['name_first' => 'Jane', 'name_last' => 'Pilot'], 'vatsim' => ['rating' => ['id' => 1]]]]),
        ]);

        // OzBays -> OzSystems -> VATSIM, without stopping at the OzSystems login page
        $this->get($this->authorizeUrl())->assertRedirect('/auth/connect/login');
        $vatsim = $this->get('/auth/connect/login')->assertRedirectContains('https://connect.test/oauth/authorize');

        // VATSIM -> OzSystems -> OzBays
        $back = $this->get('/auth/connect/validate?code=vatsim-code&state='.$this->params($vatsim)['state']);
        $this->assertStringContainsString('/oauth/authorize?', $back->headers->get('Location'));

        $done = $this->get($back->headers->get('Location'));
        $this->assertStringStartsWith(self::CALLBACK.'?', $done->headers->get('Location'));
        $this->assertSame('the-state', $this->params($done)['state']);

        $token = $this->exchange($this->params($done)['code'])->assertOk()->json('access_token');
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('account.cid', 1234567);
    }

    public function test_cancelling_at_vatsim_and_trying_again_still_ends_at_the_site(): void
    {
        Http::fake([
            'connect.test/oauth/token' => Http::response(['access_token' => 'token']),
            'connect.test/api/user' => Http::response(['data' => ['cid' => 1234567, 'vatsim' => ['rating' => ['id' => 1]]]]),
        ]);
        $this->get($this->authorizeUrl());
        $this->get('/auth/connect/login');
        $this->get('/auth/connect/validate?error=access_denied')->assertRedirect('/login');

        $vatsim = $this->get('/auth/connect/login');
        $back = $this->get('/auth/connect/validate?code=vatsim-code&state='.$this->params($vatsim)['state']);

        $this->assertStringContainsString('/oauth/authorize?', $back->headers->get('Location'));
    }

    public function test_a_silent_check_returns_to_the_site_without_prompting(): void
    {
        $response = $this->get($this->authorizeUrl(['prompt' => 'none']));

        $this->assertStringStartsWith(self::CALLBACK.'?', $response->headers->get('Location'));
        $this->assertSame('login_required', $this->params($response)['error']);
        $this->assertSame('the-state', $this->params($response)['state']);
    }

    public function test_unsafe_sign_in_requests_are_refused(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ([['code_challenge' => null], ['code_challenge_method' => 'plain'], ['state' => null], ['redirect_uri' => null], ['response_type' => 'token']] as $change) {
            $this->get($this->authorizeUrl($change))->assertStatus(400);
        }

        foreach ([['redirect_uri' => 'https://evil.test/auth/callback'], ['redirect_uri' => self::CALLBACK.'/extra'], ['client_id' => (string) Str::uuid()]] as $change) {
            $response = $this->get($this->authorizeUrl($change));
            $response->assertUnauthorized();
            $this->assertNull($response->headers->get('Location'));
        }
    }

    public function test_a_code_works_once_and_only_with_the_secret_and_verifier(): void
    {
        $this->actingAs(User::factory()->create());

        $code = fn () => $this->params($this->get($this->authorizeUrl()))['code'];

        $this->exchange($code(), ['client_secret' => 'wrong'])->assertStatus(401);
        $this->exchange($code(), ['code_verifier' => Str::random(64)])->assertStatus(400);

        $used = $code();
        $this->exchange($used)->assertOk();
        $this->exchange($used)->assertStatus(400);

        // Passport checks expiry against the real clock, so check what it was given
        $this->freezeSecond();
        $code();
        $expires = Passport::authCode()->newQuery()->max('expires_at');
        $this->assertLessThanOrEqual(62, abs(now()->diffInSeconds($expires)));
    }

    public function test_one_site_cannot_use_another_sites_code(): void
    {
        [$other, $otherSecret] = $this->makeSite('ozpax', 'https://ozpax.test/auth/callback');
        $code = $this->params($this->actingAs(User::factory()->create())->get($this->authorizeUrl()))['code'];

        $this->exchange($code, ['client_id' => $other->client_id, 'client_secret' => $otherSecret])->assertStatus(400);
    }

    public function test_refresh_tokens_cannot_be_used(): void
    {
        $code = $this->params($this->actingAs(User::factory()->create())->get($this->authorizeUrl()))['code'];
        $refresh = $this->exchange($code)->json('refresh_token') ?? 'none';

        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token', 'refresh_token' => $refresh,
            'client_id' => $this->site->client_id, 'client_secret' => $this->secret,
        ])->assertClientError();
    }

    public function test_the_two_kinds_of_token_cannot_stand_in_for_each_other(): void
    {
        $code = $this->params($this->actingAs(User::factory()->create())->get($this->authorizeUrl()))['code'];
        $userToken = $this->exchange($code)->json('access_token');

        $this->getJson('/api/v1/accounts')->assertUnauthorized();
        $this->withToken('rubbish')->getJson('/api/v1/accounts')->assertUnauthorized();
        $this->withToken($userToken)->getJson('/api/v1/accounts')->assertUnauthorized();
        $this->withToken($this->siteToken())->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_the_sync_returns_accounts_and_reflects_changes(): void
    {
        $user = User::factory()->create();
        $token = $this->siteToken();

        $first = $this->withToken($token)->getJson('/api/v1/accounts')->assertOk()->assertJsonPath('next', null);
        $this->assertSame(['VATSIM Member'], $first->json('accounts.0.roles'));
        $etag = $first->headers->get('ETag');
        $this->withToken($token)->withHeader('If-None-Match', $etag)->getJson('/api/v1/accounts')->assertStatus(304);

        $user->assignRole(Role::findByName('OzBays: PAC Contributor'));
        $second = $this->withToken($token)->withHeader('If-None-Match', $etag)->getJson('/api/v1/accounts')->assertOk();
        $this->assertSame(['OzBays: PAC Contributor', 'VATSIM Member'], $second->json('accounts.0.roles'));
        $this->assertSame(['listed as data team', 'view data'], $second->json('accounts.0.attributes'));
        $this->assertSame(['PAC' => ['view data']], $second->json('accounts.0.divisions'));

        $user->forceFill(['suspended_at' => now()])->save();
        $third = $this->withToken($token)->withHeader('If-None-Match', $etag)->getJson('/api/v1/accounts')->assertOk();
        $this->assertFalse($third->json('accounts.0.active'));
        $this->assertSame([], $third->json('accounts.0.roles'));
        $this->assertNotNull($this->site->fresh()->last_synced_at);
    }

    public function test_a_site_saves_only_its_own_editable_settings(): void
    {
        $user = User::factory()->create();
        $token = $this->siteToken();
        $url = "/api/v1/accounts/{$user->id}/settings";

        $this->withToken($token)->patchJson($url, ['settings' => ['hoppie_usage' => 0]])
            ->assertOk()->assertJsonPath('account.cid', $user->id)->assertJsonPath('account.settings.hoppie_usage', 0);
        $this->assertSame(0, (int) $user->userPreferences()->first()->hoppie_usage);

        foreach (['name_format', 'news_general', 'user_id'] as $other) {
            $this->withToken($token)->patchJson($url, ['settings' => ['hoppie_usage' => 1, $other => 1]])->assertUnprocessable();
        }
        $this->withToken($token)->patchJson($url, ['settings' => ['hoppie_usage' => 'maybe']])->assertUnprocessable();
        $this->withToken($token)->patchJson('/api/v1/accounts/1/settings', ['settings' => ['hoppie_usage' => 1]])->assertNotFound();
        $this->assertSame(0, (int) $user->userPreferences()->first()->hoppie_usage);

        $user->forceFill(['suspended_at' => now()])->save();
        $this->withToken($token)->patchJson($url, ['settings' => ['hoppie_usage' => 1]])->assertForbidden();
    }

    public function test_settings_cannot_be_saved_by_another_site_or_without_a_sites_token(): void
    {
        $user = User::factory()->create();
        $url = "/api/v1/accounts/{$user->id}/settings";
        [$ozpax, $secret] = $this->makeSite('ozpax', 'https://ozpax.test/auth/callback', Site::MEMBERS_ALL);

        $this->patchJson($url, ['settings' => ['hoppie_usage' => 0]])->assertUnauthorized();
        $this->withToken($this->siteToken($ozpax, $secret))->patchJson($url, ['settings' => ['hoppie_usage' => 0]])->assertForbidden();
        $this->assertSame(1, (int) $user->userPreferences()->first()->hoppie_usage);
    }

    public function test_the_sync_is_paged(): void
    {
        $rows = collect(range(1, 501))->map(fn ($id) => ['id' => 1000000 + $id, 'fname' => 'A', 'lname' => 'B']);
        User::insert($rows->all());
        $token = $this->siteToken();

        $first = $this->withToken($token)->getJson('/api/v1/accounts')->assertOk();
        $this->assertCount(500, $first->json('accounts'));
        $second = $this->withToken($token)->getJson('/api/v1/accounts?after='.$first->json('next'))->assertOk();
        $this->assertSame([1000501], array_column($second->json('accounts'), 'cid'));
        $this->assertNull($second->json('next'));
    }

    public function test_a_site_only_receives_its_own_members_attributes_and_settings(): void
    {
        [$site, $secret] = $this->makeSite('ozpax', 'https://ozpax.test/auth/callback');
        $member = User::factory()->create()->assignRole('Lead Developer');
        User::factory()->create();
        $site->recordSignIn($member);

        $accounts = $this->withToken($this->siteToken($site, $secret))->getJson('/api/v1/accounts')->assertOk();

        $this->assertSame([$member->id], array_column($accounts->json('accounts'), 'cid'));
        // OzPAX attributes only: a Lead Developer has every one
        $this->assertEqualsCanonicalizing(Permission::where('site', 'ozpax')->pluck('name')->all(), $accounts->json('accounts.0.attributes'));
        $this->assertNotContains('view console', $accounts->json('accounts.0.attributes'));
        $this->assertSame([], $accounts->json('accounts.0.settings'));

        $ozbays = $this->withToken($this->siteToken())->getJson('/api/v1/accounts');
        $lead = collect($ozbays->json('accounts'))->firstWhere('cid', $member->id);
        $this->assertContains('delete airports', $lead['attributes']);
        $this->assertNotContains('manage roles', $lead['attributes']);
    }

    public function test_turning_a_site_off_or_changing_its_secret_stops_it_at_once(): void
    {
        $lead = User::factory()->create()->assignRole('Lead Developer');
        $token = $this->siteToken();

        $this->actingAs($lead)->post("/admin/sites/{$this->site->id}/secret")->assertSessionHas('secret');
        $this->withToken($token)->getJson('/api/v1/accounts')->assertUnauthorized();
        $this->assertNull($this->siteToken());

        $this->secret = session('secret');
        $token = $this->siteToken();
        $this->assertNotNull($token);

        $this->put("/admin/sites/{$this->site->id}", ['name' => 'OzBays', 'members' => 'all', 'redirect_uris' => self::CALLBACK, 'enabled' => 0])->assertSessionHas('success');
        $this->withToken($token)->getJson('/api/v1/accounts')->assertUnauthorized();
        $this->assertNull($this->siteToken());
        Once::flush();
        $this->assertNull($this->get($this->authorizeUrl())->headers->get('Location'));
    }

    public function test_sites_are_managed_by_those_with_the_attribute(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/sites')->assertForbidden();
        $this->post('/admin/sites', [])->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('Lead Developer'));
        $this->get('/admin/sites')->assertOk()->assertSee('Ozbays');
        $this->get('/admin/sites/create')->assertOk();

        $this->post('/admin/sites', ['key' => 'ozserver', 'name' => 'OzServer', 'members' => 'signed_in', 'redirect_uris' => "https://ozserver.org/auth/callback\r\nhttp://127.0.0.1:8002/auth/callback"])->assertSessionHas('secret');
        $site = Site::where('key', 'ozserver')->sole();
        $this->assertSame(['https://ozserver.org/auth/callback', 'http://127.0.0.1:8002/auth/callback'], $site->client->redirect_uris);
        $this->assertNotSame(session('secret'), $site->client->getAttributes()['secret']);
        $this->get("/admin/sites/{$site->id}/edit")->assertOk()->assertSee($site->client_id);

        foreach (['http://ozbays.org/cb', 'https://*.ozbays.org/cb', 'javascript:alert(1)', 'https://user@evil.test/cb', 'https://a.test/cb#x', 'nonsense'] as $bad) {
            $this->post('/admin/sites', ['key' => 'bad', 'name' => 'Bad', 'members' => 'all', 'redirect_uris' => $bad])->assertSessionHasErrors('redirect_uris.0');
        }
    }

    public function test_suspending_ends_sessions_and_blocks_signing_in(): void
    {
        $lead = User::factory()->create()->assignRole('Lead Developer');
        $user = User::factory()->create();

        $code = $this->params($this->actingAs($user)->get($this->authorizeUrl()))['code'];
        $token = $this->exchange($code)->json('access_token');

        $this->actingAs($lead)->post("/admin/users/{$user->id}/suspend")->assertSessionHas('success');
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        $this->actingAs($user->fresh())->get($this->authorizeUrl())->assertRedirect('/login');
        $this->assertGuest();

        $this->actingAs($lead)->post("/admin/users/{$user->id}/unsuspend")->assertSessionHas('success');
        $this->assertTrue($user->fresh()->isActive());
    }

    public function test_nobody_can_suspend_themselves_or_someone_more_powerful(): void
    {
        $lead = User::factory()->create()->assignRole('Lead Developer');
        $staff = User::factory()->create()->assignRole(Role::create(['name' => 'Staff'])->givePermissionTo('suspend users'));

        $this->actingAs($staff)->post("/admin/users/{$lead->id}/suspend")->assertForbidden();
        $this->post("/admin/users/{$staff->id}/suspend")->assertForbidden();
        $this->actingAs(User::factory()->create())->post("/admin/users/{$staff->id}/suspend")->assertForbidden();

        $this->assertTrue($lead->fresh()->isActive());
    }

    public function test_sign_out_everywhere_ends_older_sessions_only(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['signed_in_at' => now()->getTimestamp()])->post('/logout/everywhere')->assertRedirect('/');
        $this->assertGuest();

        $this->travel(1)->minutes();
        $user->refresh();
        $this->assertNotNull($user->sessions_valid_from);
        $this->actingAs($user)->withSession(['signed_in_at' => now()->subHour()->getTimestamp()])->get('/profile')->assertRedirect('/login');
        $this->actingAs($user)->withSession(['signed_in_at' => now()->getTimestamp()])->get('/profile')->assertOk();
    }

    /** @return array{Site, string} */
    private function makeSite(string $key, string $callback, string $members = Site::MEMBERS_SIGNED_IN): array
    {
        $secret = Str::random(64);
        $client = Passport::client()->forceFill([
            'name' => $key, 'secret' => $secret, 'redirect_uris' => [$callback],
            'grant_types' => ['authorization_code', 'client_credentials'], 'revoked' => false,
        ]);
        $client->save();

        return [Site::create(['key' => $key, 'name' => ucfirst($key), 'members' => $members, 'client_id' => $client->id, 'enabled' => true]), $secret];
    }

    /** Signs $user in to the site from start to finish, ending with the site reading their account. */
    private function signInToSite(User $user): TestResponse
    {
        Once::flush();
        $code = $this->params($this->actingAs($user)->get($this->authorizeUrl()))['code'];
        $token = $this->exchange($code)->json('access_token');

        return $this->withToken($token)->getJson('/api/v1/me');
    }

    private function authorizeUrl(array $changes = []): string
    {
        return '/oauth/authorize?'.http_build_query(array_filter(array_merge([
            'client_id' => $this->site->client_id,
            'redirect_uri' => self::CALLBACK,
            'response_type' => 'code',
            'state' => 'the-state',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], $changes)));
    }

    private function exchange(string $code, array $changes = []): TestResponse
    {
        return $this->postJson('/oauth/token', array_merge([
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::CALLBACK,
            'client_id' => $this->site->client_id, 'client_secret' => $this->secret, 'code_verifier' => $this->verifier,
        ], $changes));
    }

    private function siteToken(?Site $site = null, ?string $secret = null): ?string
    {
        Once::flush(); // Passport remembers the client for the length of a request, which here is the whole test

        return $this->postJson('/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => ($site ?? $this->site)->client_id, 'client_secret' => $secret ?? $this->secret,
        ])->json('access_token');
    }

    private function params(TestResponse $response): array
    {
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query;
    }

    public function test_the_nightly_cleanup_of_old_tokens_finishes(): void
    {
        $token = fn (string $id, $expires) => DB::table('oauth_access_tokens')->insert([
            'id' => $id, 'client_id' => (string) Str::uuid(), 'revoked' => false, 'expires_at' => $expires,
        ]);
        $token('old', now()->subDays(8));
        $token('current', now()->addMinutes(5));

        $this->artisan('passport:purge')->assertSuccessful();

        $this->assertDatabaseMissing('oauth_access_tokens', ['id' => 'old']);
        $this->assertDatabaseHas('oauth_access_tokens', ['id' => 'current']);
    }
}
