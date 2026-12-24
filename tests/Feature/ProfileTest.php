<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'name_format' => 1,
        'gdpr_subscribed_emails' => 1,
        'email_feedback' => 0,
        'news_general' => 1,
        'ozbays_updates' => 0,
        'ozpax_updates' => 0,
        'ozserver_updates' => 1,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['discord.api' => 'https://discord.test/api', 'discord.guild_id' => 'guild']);
    }

    public function test_profile_shows_the_members_details(): void
    {
        $user = User::factory()->create(['fname' => 'Jane', 'lname' => 'Pilot']);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('Jane Pilot')
            ->assertSee((string) $user->id)
            ->assertSee('VATSIM Member')
            ->assertSee('Link Discord');
    }

    public function test_profile_shows_a_linked_discord_account(): void
    {
        $user = User::factory()->withDiscord()->create(['discord_username' => 'janepilot']);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('janepilot')
            ->assertSee('Join the server')
            ->assertSee('Unlink')
            ->assertSeeInOrder(['Discord announcements', 'General announcements', 'OzBays updates', 'OzServer updates', 'OzPAX updates'])
            ->assertDontSee('News articles')
            ->assertSee('cdn.discordapp.com/embed/avatars/', false);
    }

    public function test_profile_update_saves_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', self::VALID)->assertRedirect('/profile')->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue($user->gdpr_subscribed_emails);
        $this->assertSame(1, $user->userPreferences->name_format);
        $this->assertSame(1, $user->userPreferences->hoppie_usage); // changed on OzBays, not here
        $this->assertSame(0, $user->userPreferences->ozpax_updates);
        $this->assertSame(1, $user->userPreferences->ozserver_updates);
        $this->assertSame(0, $user->userPreferences->ozbays_updates);
        $this->assertSame($user->fname.' - '.$user->id, $user->fullName('FLC'));
    }

    public function test_profile_update_validates_input(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', ['name_format' => 9] + self::VALID)->assertSessionHasErrors('name_format');
    }

    public function test_discord_link_callback_links_the_account(): void
    {
        $user = User::factory()->create();
        $this->fakeDiscord(['id' => '555', 'username' => 'janepilot', 'avatar' => 'hash']);

        $this->actingAs($user)
            ->withSession(['discord_oauth' => ['intent' => 'link', 'state' => 'abc']])
            ->get('/profile/discord/callback?code=xyz&state=abc')
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('555', $user->discord_user_id);
        $this->assertSame('https://cdn.discordapp.com/avatars/555/hash.png', $user->discord_avatar);
        $this->assertFalse($user->discord_member);
        $this->get('/profile')->assertSee('Join the server');
    }

    public function test_linking_someone_already_in_the_server_gives_their_roles_and_stops_offering_to_join(): void
    {
        config(['discord.sync.enabled' => true, 'discord.sync.unlinked_role' => '800', 'discord.sync.relink_role' => '850']);
        $user = User::factory()->create();
        Role::findByName('VATSIM Member')->update(['discord_role_id' => '501']);
        $this->fakeDiscord(['id' => '555', 'username' => 'janepilot', 'avatar' => null], ['user' => ['id' => '555', 'username' => 'janepilot'], 'nick' => null, 'roles' => ['800', '850']]);

        $this->actingAs($user)
            ->withSession(['discord_oauth' => ['intent' => 'refresh', 'state' => 'abc']])
            ->get('/profile/discord/callback?code=xyz&state=abc')
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'Your server roles are up to date'));

        $this->assertTrue($user->fresh()->discord_member);
        $sent = fn (string $method, string $path) => Http::assertSent(fn ($request) => $request->method() === $method && $request->url() === "https://discord.test/api/guilds/guild/members/555{$path}");
        $sent('PUT', '/roles/501');
        $sent('DELETE', '/roles/800');
        $sent('DELETE', '/roles/850');
        $sent('PATCH', '');
        $this->get('/profile')->assertSee('In the Discord server')->assertDontSee('Join the server');
    }

    public function test_a_link_is_kept_when_discord_cannot_be_reached_about_the_server(): void
    {
        $user = User::factory()->create();
        Http::fake([
            'discord.test/api/oauth2/token' => Http::response(['access_token' => 'token', 'refresh_token' => 'refresh', 'expires_in' => 604800]),
            'discord.test/api/users/@me' => Http::response(['id' => '555', 'username' => 'janepilot', 'avatar' => null]),
            'discord.test/api/guilds/*' => Http::response([], 500),
        ]);

        $this->actingAs($user)
            ->withSession(['discord_oauth' => ['intent' => 'link', 'state' => 'abc']])
            ->get('/profile/discord/callback?code=xyz&state=abc')
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'within 10 minutes'));

        $this->assertSame('555', $user->fresh()->discord_user_id);
    }

    public function test_discord_join_callback_adds_the_member_to_the_server(): void
    {
        $user = User::factory()->create();
        $this->fakeDiscord(['id' => '555', 'username' => 'janepilot', 'avatar' => null], ['user' => ['id' => '555', 'username' => 'janepilot'], 'roles' => []]);

        $this->actingAs($user)
            ->withSession(['discord_oauth' => ['intent' => 'join', 'state' => 'abc']])
            ->get('/profile/discord/callback?code=xyz&state=abc')
            ->assertSessionHas('success');

        $this->assertTrue($user->fresh()->discord_member);
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request->url() === 'https://discord.test/api/guilds/guild/members/555');
    }

    public function test_a_discord_account_cannot_be_linked_twice(): void
    {
        User::factory()->create(['discord_user_id' => '555']);
        $user = User::factory()->create();
        $this->fakeDiscord(['id' => '555', 'username' => 'janepilot', 'avatar' => null]);

        $this->actingAs($user)
            ->withSession(['discord_oauth' => ['intent' => 'link', 'state' => 'abc']])
            ->get('/profile/discord/callback?code=xyz&state=abc')
            ->assertSessionHas('error');

        $this->assertNull($user->fresh()->discord_user_id);
    }

    public function test_discord_callback_rejects_a_mismatched_state(): void
    {
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['discord_oauth' => ['intent' => 'link', 'state' => 'abc']])
            ->get('/profile/discord/callback?code=xyz&state=nope')
            ->assertSessionHas('error');

        Http::assertNothingSent();
    }

    public function test_unlink_removes_discord_and_leaves_the_server(): void
    {
        Http::fake(['discord.test/*' => Http::response(null, 204)]);
        $user = User::factory()->withDiscord()->create(['discord_member' => true]);
        $discordId = $user->discord_user_id;

        $this->actingAs($user)->post('/profile/discord/unlink')->assertSessionHas('success');

        $user->refresh();
        $this->assertNull($user->discord_user_id);
        $this->assertFalse($user->discord_member);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), "/members/{$discordId}"));
    }

    public function test_linking_keeps_the_discord_sign_in_encrypted(): void
    {
        $user = User::factory()->create();
        $this->fakeDiscord(['id' => '555', 'username' => 'janepilot', 'avatar' => null]);

        $this->actingAs($user)
            ->withSession(['discord_oauth' => ['intent' => 'link', 'state' => 'abc']])
            ->get('/profile/discord/callback?code=xyz&state=abc');

        $user->refresh();
        $this->assertTrue($user->hasStoredDiscordAuthorization());
        $this->assertSame('refresh', $user->discord_refresh_token);
        $this->assertNotSame('refresh', \DB::table('users')->where('id', $user->id)->value('discord_refresh_token'));
        $this->assertArrayNotHasKey('discord_refresh_token', $user->toArray());
    }

    public function test_a_member_linked_before_sign_ins_were_kept_is_offered_a_refresh_that_keeps_one(): void
    {
        $user = User::factory()->create(['discord_user_id' => '555', 'discord_username' => 'janepilot']);

        $this->actingAs($user)->get('/profile')->assertSee('Refresh Discord connection');

        $this->get('/profile/discord/refresh')->assertRedirectContains('discord.com/oauth2/authorize');
        $state = session('discord_oauth.state');
        $this->fakeDiscord(['id' => '555', 'username' => 'janepilot', 'avatar' => null]);
        $this->get("/profile/discord/callback?code=xyz&state={$state}")->assertSessionHas('success', fn ($message) => str_contains($message, 'refreshed'));

        $this->assertTrue($user->fresh()->hasStoredDiscordAuthorization());
        $this->get('/profile')->assertDontSee('Refresh Discord connection');
    }

    public function test_relinking_asks_someone_not_signed_in_to_sign_in_first_and_comes_back(): void
    {
        $this->get('/profile/discord/refresh')->assertRedirect('/login');
    }

    public function test_unlinking_forgets_the_discord_sign_in(): void
    {
        $user = User::factory()->create(['discord_user_id' => '555']);
        $user->rememberDiscordAuthorization(['access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 600]);
        $user->save();

        $this->actingAs($user)->post('/profile/discord/unlink');

        $this->assertNull($user->fresh()->discord_refresh_token);
        $this->assertNull($user->fresh()->discord_access_token);
    }

    /** @param array|null $member the member in the server, or null when they are not in it */
    private function fakeDiscord(array $discordUser, ?array $member = null): void
    {
        Http::fake([
            'discord.test/api/oauth2/token' => Http::response(['access_token' => 'token', 'refresh_token' => 'refresh', 'expires_in' => 604800]),
            'discord.test/api/users/@me' => Http::response($discordUser),
            'discord.test/api/guilds/*' => fn ($request) => match (true) {
                $request->method() !== 'GET' => Http::response(null, 201),
                $member === null => Http::response(['message' => 'Unknown Member'], 404),
                default => Http::response($member),
            },
        ]);
    }
}
