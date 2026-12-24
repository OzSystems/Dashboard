<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WelcomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_member_is_welcomed_on_any_page_until_they_say_they_understand(): void
    {
        $user = User::factory()->create(['fname' => 'Jane']);
        $this->actingAs($user);

        foreach (['/', '/profile', '/profile'] as $page) { // seeing it is not enough to stop it
            $this->get($page)->assertOk()->assertSee('Welcome to OzSystems, Jane!')->assertSee('I understand');
        }

        $this->from('/profile')->post('/welcome')->assertRedirect('/profile');

        $this->assertNotNull($user->fresh()->welcomed_at);
        $this->actingAs($user->fresh())->get('/')->assertOk()->assertDontSee('Welcome to OzSystems, Jane!');
        $this->actingAs(User::factory()->create())->get('/')->assertSee('I understand'); // only for them
    }

    public function test_it_says_how_to_join_discord_and_where_to_change_notifications(): void
    {
        $this->actingAs(User::factory()->create())->get('/')
            ->assertSee('Join the Discord server')
            ->assertSee(route('profile.discord.join'), false)
            ->assertSee(route('profile.show').'#news', false);

        $this->actingAs(User::factory()->withDiscord()->create(['discord_member' => true]))->get('/')
            ->assertSee('Get involved on Discord')
            ->assertSee('/bug')
            ->assertSee('/feature')
            ->assertDontSee('Join the Discord server');
    }

    public function test_guests_are_not_shown_it_and_cannot_dismiss_it(): void
    {
        $this->get('/')->assertOk()->assertDontSee('I understand');
        $this->post('/welcome')->assertRedirect('/login');
    }
}
