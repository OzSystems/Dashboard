<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'name_format' => 1,
        'gdpr_subscribed_emails' => 1,
        'email_feedback' => 0,
        'news_general' => 1,
        'news_notifications' => 0,
        'ozbays_updates' => 0,
        'hoppie_usage' => 0,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        config(['discord.api' => 'https://discord.test/api', 'discord.guild_id' => 'guild']);
    }

    public function test_profile_shows_the_members_details(): void
    {
        $user = User::factory()->create(['fname' => 'Jane', 'lname' => 'Pilot']);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('Jane Pilot')
            ->assertSee((string) $user->id)
            ->assertSee('Pilot')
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
            ->assertSee('cdn.discordapp.com/embed/avatars/', false);
    }

    public function test_profile_update_saves_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', self::VALID)->assertRedirect('/profile')->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue($user->gdpr_subscribed_emails);
        $this->assertSame(1, $user->userPreferences->name_format);
        $this->assertSame(0, $user->userPreferences->hoppie_usage);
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
    }

    public function test_discord_join_callback_adds_the_member_to_the_server(): void
    {
        $user = User::factory()->create();
        $this->fakeDiscord(['id' => '555', 'username' => 'janepilot', 'avatar' => null]);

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

    private function fakeDiscord(array $discordUser): void
    {
        Http::fake([
            'discord.test/api/oauth2/token' => Http::response(['access_token' => 'token']),
            'discord.test/api/users/@me' => Http::response($discordUser),
            'discord.test/api/guilds/*' => Http::response(null, 201),
        ]);
    }
}
