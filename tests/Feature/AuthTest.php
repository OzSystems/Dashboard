<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['connect.endpoint' => 'https://connect.test', 'discord.api' => 'https://discord.test/api']);
    }

    public function test_public_pages_load(): void
    {
        $this->get('/')->assertOk()->assertSee('OzBays')->assertSee('OzServer')->assertSee('OzPAX');
        $this->get('/login')->assertOk()->assertSee('Sign in with VATSIM');
    }

    public function test_the_privacy_policy_is_public_and_linked(): void
    {
        $this->get('/policy/privacy')->assertOk()->assertSee('Privacy Policy')->assertSee('mailto:joshua@ozsystems.org')->assertSee('@joshuam02');
        $this->get('/login')->assertSee('/policy/privacy');
        $this->get('/')->assertSee('/policy/privacy');
    }

    public function test_the_privacy_policy_shows_what_changed_in_its_current_version(): void
    {
        $page = $this->get('/policy/privacy')->assertOk()->assertSee('Earlier versions')->getContent();

        $this->assertSame(1, preg_match('/Version ([\d.]+)\. Last updated/', $page, $version));
        $this->assertStringContainsString("What changed in version {$version[1]}", $page);
        $this->assertStringContainsString('class="changed"', $page, 'Mark the new wording with $changedIn()');

        // Each change links to a section that is there and tagged
        $this->assertNotSame(0, preg_match_all('/href="#section-(\d+)"/', $page, $links));
        foreach ($links[1] as $section) {
            $this->assertMatchesRegularExpression("/<h2 id=\"section-{$section}\">[^<]*<span[^>]*>Updated</", $page);
        }
    }

    public function test_the_animated_logo_is_only_on_the_homepage(): void
    {
        $response = $this->get('/')->assertOk()->assertSee('class="logo-live"', false);
        foreach (config('ozsystems.projects') as $project) {
            $response->assertSee('--light: '.$project['accent'], false)->assertSee($project['name'].'</text>', false);
        }
        $this->assertSame(3, preg_match_all('/--flicker: logo-flicker-[2-5]; --up: [\d.]+s; --for: [\d.]+s/', $response->getContent()));

        foreach (['/login', '/policy/privacy'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('logo-live', false);
        }
    }

    public function test_wrapped_is_public_and_says_it_returns_in_2027(): void
    {
        $this->get('/wrapped')->assertOk()
            ->assertSee('unavailable in 2026')->assertSee('2027')
            ->assertSee('OzBays')->assertSee('OzServer')->assertSee('OzPAX');
    }

    public function test_guests_are_sent_to_login_from_profile(): void
    {
        $this->get('/profile')->assertRedirect('/login');
    }

    public function test_signed_in_members_are_sent_to_their_profile_from_login(): void
    {
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/profile');
    }

    public function test_connect_login_redirects_to_vatsim_with_state(): void
    {
        $response = $this->get('/auth/connect/login');

        $response->assertRedirectContains('https://connect.test/oauth/authorize');
        $this->assertStringContainsString('state='.session('oauth_state.connect'), $response->headers->get('Location'));
    }

    public function test_connect_callback_creates_the_account_with_preferences_and_default_role(): void
    {
        $this->fakeConnect(['cid' => 1234567, 'personal' => ['name_first' => 'Jane', 'name_last' => 'Pilot', 'email' => 'jane@example.com'], 'vatsim' => ['rating' => ['id' => 1]]]);

        $this->withSession(['oauth_state.connect' => 'abc'])
            ->get('/auth/connect/validate?code=xyz&state=abc')
            ->assertRedirect('/profile');

        $user = User::find(1234567);
        $this->assertNotNull($user);
        $this->assertSame('Jane', $user->fname);
        $this->assertSame('jane@example.com', $user->email);
        $this->assertTrue($user->hasRole('VATSIM Member'));
        $this->assertNotNull($user->userPreferences);
        $this->assertAuthenticatedAs($user);
    }

    public function test_connect_callback_refreshes_an_existing_account(): void
    {
        $user = User::factory()->create(['id' => 1234567, 'fname' => 'Old']);
        $user->getUserPreferencesOrCreate()->update(['name_format' => 3]);

        $this->fakeConnect(['cid' => 1234567, 'personal' => ['name_first' => 'New', 'name_last' => 'Name'], 'vatsim' => ['rating' => ['id' => 1]]]);

        $this->withSession(['oauth_state.connect' => 'abc'])->get('/auth/connect/validate?code=xyz&state=abc');

        $this->assertSame('New', $user->fresh()->fname);
        $this->assertSame(3, $user->fresh()->userPreferences->name_format);
        $this->assertSame(1, User::count());
    }

    public function test_a_new_members_ratings_are_fetched_at_their_first_sign_in_only(): void
    {
        $this->fakeConnect(['cid' => 1234567, 'personal' => ['name_first' => 'Jane'], 'vatsim' => ['rating' => ['id' => 4]]]);

        foreach ([1, 2] as $time) {
            $this->withSession(['oauth_state.connect' => 'abc'])->get('/auth/connect/validate?code=xyz&state=abc')->assertRedirect('/profile');
            $this->assertSame('S3 (Senior Student)', User::find(1234567)->vatsimRating('rating'));
        }

        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), 'api.vatsim.net')));
    }

    public function test_connect_callback_rejects_a_mismatched_state(): void
    {
        Http::fake();

        $this->withSession(['oauth_state.connect' => 'abc'])
            ->get('/auth/connect/validate?code=xyz&state=wrong')
            ->assertRedirect('/login')
            ->assertSessionHas('error');

        Http::assertNothingSent();
        $this->assertGuest();
    }

    public function test_connect_callback_requires_vatsim_details(): void
    {
        $this->fakeConnect(['cid' => 1234567, 'personal' => ['name_first' => 'Jane']]);

        $this->withSession(['oauth_state.connect' => 'abc'])
            ->get('/auth/connect/validate?code=xyz&state=abc')
            ->assertRedirect('/login')
            ->assertSessionHas('error');

        $this->assertSame(0, User::count());
    }

    public function test_discord_login_signs_in_a_linked_member(): void
    {
        $user = User::factory()->create(['discord_user_id' => '555']);
        $this->fakeDiscordUser(['id' => '555', 'username' => 'janepilot', 'avatar' => 'abc']);

        $this->withSession(['oauth_state.discord_login' => 'abc'])
            ->get('/auth/discord/callback?code=xyz&state=abc')
            ->assertRedirect('/profile');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('janepilot', $user->fresh()->discord_username);
        $this->assertSame('token', $user->fresh()->discord_access_token); // kept for the role sync
    }

    public function test_discord_login_rejects_an_unlinked_account(): void
    {
        $this->fakeDiscordUser(['id' => '999', 'username' => 'stranger', 'avatar' => null]);

        $this->withSession(['oauth_state.discord_login' => 'abc'])
            ->get('/auth/discord/callback?code=xyz&state=abc')
            ->assertRedirect('/login')
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_logout(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/');

        $this->assertGuest();
    }

    private function fakeConnect(array $data): void
    {
        Http::fake([
            'connect.test/oauth/token' => Http::response(['access_token' => 'token']),
            'connect.test/api/user' => Http::response(['data' => $data]),
            'api.vatsim.net/*' => Http::response(['id' => $data['cid'] ?? 0, 'rating' => 4, 'pilotrating' => 1, 'militaryrating' => 0]),
        ]);
        Http::preventStrayRequests();
    }

    private function fakeDiscordUser(array $discordUser): void
    {
        Http::fake([
            'discord.test/api/oauth2/token' => Http::response(['access_token' => 'token']),
            'discord.test/api/users/@me' => Http::response($discordUser),
        ]);
    }
}
