<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\Attributes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_makes_the_starting_roles_and_attributes(): void
    {
        $this->assertSame([1, 2, 3, 4, 99, 100, 101], Role::orderBy('id')->pluck('id')->all());
        $this->assertTrue(Role::findByName('OzBays: PAC Maintainer')->hasPermissionTo('approve changes'));
        $this->assertSame(Permission::count(), Role::findByName('Lead Developer')->permissions()->count());
    }

    public function test_members_without_the_attributes_are_kept_out(): void
    {
        $pilot = User::factory()->create();

        foreach (['/admin/users', "/admin/users/{$pilot->id}", '/admin/roles', '/admin/roles/create'] as $url) {
            $this->get($url)->assertRedirect('/login');
            $this->actingAs($pilot)->get($url)->assertForbidden();
            auth()->logout();
        }

        $this->actingAs($pilot)->post("/admin/users/{$pilot->id}/roles", ['role' => 1])->assertForbidden();
        $this->assertFalse($pilot->fresh()->isLeadDeveloper());
    }

    public function test_the_user_list_can_be_searched_and_filtered(): void
    {
        $lead = $this->lead();
        $jane = User::factory()->create(['fname' => 'Janette', 'lname' => 'Pilotson']);
        $sam = User::factory()->withDiscord()->create(['fname' => 'Samwise', 'discord_username' => 'samgee']);

        $this->actingAs($lead)->get('/admin/users')->assertOk()->assertSee('Janette')->assertSee('Samwise');
        $this->get('/admin/users?search=Janette+Pil')->assertSee('Janette')->assertDontSee('Samwise');
        $this->get("/admin/users?search={$sam->id}")->assertSee('Samwise')->assertDontSee('Janette');
        $this->get('/admin/users?search=samgee')->assertSee('aria-label="Linked"', false)->assertSee('Samwise')->assertDontSee('Janette');
        $this->get('/admin/users?role=1')->assertSee((string) $lead->id)->assertDontSee('Janette');
        $this->get("/admin/users/{$jane->id}")->assertOk()->assertSee('Janette Pilotson')->assertSee('Give role');
    }

    public function test_the_user_list_shows_who_is_in_the_discord_server(): void
    {
        User::factory()->withDiscord()->create(['fname' => 'Janette', 'discord_member' => true]);
        User::factory()->withDiscord()->create(['fname' => 'Samwise', 'discord_member' => false]);
        User::factory()->create(['fname' => 'Newbie']);

        $this->actingAs($this->lead())->get('/admin/users?search=Janette')
            ->assertSee('aria-label="Linked"', false)->assertSee('aria-label="In the server"', false)->assertDontSee('aria-label="Not in the server"', false);
        $this->get('/admin/users?search=Samwise')
            ->assertSee('aria-label="Linked"', false)->assertSee('aria-label="Not in the server"', false)->assertDontSee('aria-label="In the server"', false);
        $this->get('/admin/users?search=Newbie')
            ->assertSee('aria-label="Not linked"', false)->assertDontSee('in the server"', false)->assertDontSee('In the server"', false);
    }

    public function test_the_user_list_shows_and_filters_by_connected_projects(): void
    {
        [$bays, $pax] = collect(['OzBays', 'OzPAX'])->map(fn (string $name) => Site::create([
            'key' => strtolower($name), 'name' => $name, 'client_id' => (string) Str::uuid(),
        ]))->all();
        $jane = User::factory()->create(['fname' => 'Janette']);
        $sam = User::factory()->create(['fname' => 'Samwise']);
        User::factory()->create(['fname' => 'Newbie']);
        $this->travelTo('2026-12-20 10:30:00', fn () => $bays->recordSignIn($jane));
        $bays->recordSignIn($sam);
        $pax->recordSignIn($sam);

        $this->actingAs($this->lead())->get('/admin/users')->assertOk()
            ->assertSee('alt="OzBays"', false)->assertSee('alt="OzPAX"', false)->assertSee('Newbie');
        $this->get('/admin/users?project=ozbays')->assertSee('Janette')->assertSee('Samwise')->assertDontSee('Newbie');
        $this->get('/admin/users?search=Janette')->assertSee('alt="OzBays"', false)->assertDontSee('alt="OzPAX"', false)->assertSee('aria-label="Not linked"', false);
        $this->get('/admin/users?project=ozpax')->assertSee('Samwise')->assertDontSee('Janette')->assertDontSee('Newbie');
        $this->get('/admin/users?project=ozpax&search=Janette')->assertDontSee('Samwise')->assertSee('No users found.');
        $this->get('/admin/users?project=none')->assertSee('Newbie')->assertDontSee('Janette')->assertDontSee('Samwise');
        $this->get('/admin/users?project=unknown')->assertSee('Janette')->assertSee('Newbie');

        $this->get("/admin/users/{$jane->id}")->assertOk()->assertSee('20 Dec 2026, 10:30Z')->assertSee('OzBays');
    }

    public function test_roles_are_given_and_removed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->lead())->post("/admin/users/{$user->id}/roles", ['role' => 2])->assertSessionHas('success');
        $this->assertTrue($user->fresh()->hasRole('OzBays: PAC Maintainer'));

        $this->delete("/admin/users/{$user->id}/roles/2")->assertSessionHas('success');
        $this->assertFalse($user->fresh()->hasRole('OzBays: PAC Maintainer'));
    }

    public function test_the_last_lead_developer_cannot_be_removed(): void
    {
        $lead = $this->lead();

        $this->actingAs($lead)->delete("/admin/users/{$lead->id}/roles/1")->assertSessionHas('error');

        $this->assertTrue($lead->fresh()->isLeadDeveloper());
    }

    public function test_nobody_can_give_out_a_role_above_their_own(): void
    {
        $staff = $this->staff(['edit user data', 'view user data']);

        $this->actingAs($staff)->post("/admin/users/{$staff->id}/roles", ['role' => 1])->assertForbidden();
        $this->post("/admin/users/{$staff->id}/roles", ['role' => 2])->assertForbidden();
        $this->assertFalse($staff->fresh()->hasAnyRole(['Lead Developer', 'OzBays: PAC Maintainer']));
        $this->get("/admin/users/{$staff->id}")->assertOk()->assertDontSee('>Lead Developer</option>', false);
    }

    public function test_a_role_is_made_with_attributes(): void
    {
        $this->actingAs($this->lead())->get('/admin/roles/create')->assertOk()->assertSee('manage news');

        $this->post('/admin/roles', [
            'name' => 'Event Staff',
            'discord_role_ids' => "123456789012345678\r\n 223456789012345678 \r\n123456789012345678\r\n",
            'attributes' => [$this->attribute('manage news')],
        ])->assertRedirect('/admin/roles');

        $role = Role::findByName('Event Staff');
        $this->assertSame(['manage news'], $role->permissions->pluck('name')->all());
        $this->assertSame(['123456789012345678', '223456789012345678'], $role->discord_role_ids);
        $this->get("/admin/roles/{$role->id}/edit")->assertSee("123456789012345678\n223456789012345678</textarea>", false);

        $user = User::factory()->create()->assignRole('Event Staff');
        $this->assertTrue($user->can('manage news'));
        $this->assertFalse($user->can('manage roles'));
        $this->assertSame('Event Staff', $user->fresh()->highestRole()->name);
        $this->get('/admin/roles')->assertSee('Event Staff');
    }

    public function test_roles_can_share_a_discord_role_and_have_them_all_cleared(): void
    {
        $this->actingAs($this->lead());
        $this->put('/admin/roles/2', ['name' => 'OzBays: PAC Maintainer', 'discord_role_ids' => "123456789012345678\n999456789012345678"])->assertSessionHas('success');
        $this->put('/admin/roles/3', ['name' => 'OzBays: PAC Contributor', 'discord_role_ids' => "223456789012345678\n999456789012345678"])->assertSessionHas('success');

        $this->assertSame(['123456789012345678', '999456789012345678'], Role::find(2)->discord_role_ids);
        $this->assertSame(['223456789012345678', '999456789012345678'], Role::find(3)->discord_role_ids);

        $this->put('/admin/roles/3', ['name' => 'OzBays: PAC Contributor', 'discord_role_ids' => ''])->assertSessionHas('success');
        $this->assertNull(Role::find(3)->discord_role_ids);
    }

    public function test_a_roles_attributes_are_changed(): void
    {
        $this->actingAs($this->lead())->get('/admin/roles/3/edit')->assertOk();
        $this->put('/admin/roles/3', ['name' => 'OzBays: PAC Contributor', 'attributes' => [$this->attribute('manage news')]])->assertSessionHas('success');

        $this->assertSame(['manage news'], Role::find(3)->permissions->pluck('name')->all());
    }

    public function test_lead_developer_always_keeps_every_attribute(): void
    {
        $this->actingAs($this->lead())->put('/admin/roles/1', ['name' => 'Renamed', 'attributes' => []]);

        $this->assertSame('Lead Developer', Role::find(1)->name);
        $this->assertSame(Permission::count(), Role::find(1)->permissions()->count());
    }

    public function test_a_role_manager_cannot_exceed_their_own_attributes(): void
    {
        $staff = $this->staff(['manage roles', 'manage news']);
        $this->actingAs($staff);

        $this->post('/admin/roles', ['name' => 'Sneaky', 'attributes' => [$this->attribute('delete users')]])->assertForbidden();
        $this->get('/admin/roles/1/edit')->assertForbidden();
        $this->put('/admin/roles/2', ['name' => 'OzBays: PAC Maintainer', 'attributes' => []])->assertForbidden();
        $this->post('/admin/roles', [
            'name' => 'Writers', 'discord_role_ids' => '123456789012345678', 'attributes' => [$this->attribute('manage news')],
        ])->assertSessionHas('success');

        $this->assertFalse(Role::where('name', 'Sneaky')->exists());
        $this->assertNull(Role::findByName('Writers')->discord_role_ids);
    }

    public function test_the_role_order_is_saved_and_decides_seniority(): void
    {
        $this->assertSame([1, 2, 100, 3, 101, 4, 99], $this->order());
        $user = User::factory()->create()->assignRole('OzBays: PAC Contributor', 'Developer');
        $this->assertSame('OzBays: PAC Contributor', $user->fresh()->highestRole()->name);

        $this->actingAs($this->lead())->put('/admin/roles/order', ['order' => [4, 1, 3, 2, 100, 101, 99]])->assertSessionHas('success');

        $this->assertSame([4, 1, 3, 2, 100, 101, 99], $this->order());
        $this->assertSame('Developer', $user->fresh()->highestRole()->name);
        $this->get('/admin/roles')->assertSeeInOrder(['Move Developer up', 'Move Lead Developer up', 'Move OzBays: PAC Contributor up', 'Move OzBays: PAC Maintainer up', 'Move VATSIM Member up']);
    }

    public function test_an_incomplete_or_invalid_role_order_is_not_saved(): void
    {
        $this->actingAs($this->lead());

        $this->put('/admin/roles/order', ['order' => [4, 1, 3, 2, 100, 101]])->assertSessionHas('error');
        $this->put('/admin/roles/order', ['order' => [4, 1, 3, 2, 100, 101, 12345]])->assertSessionHas('error');
        $this->put('/admin/roles/order', ['order' => [4, 4, 1, 3, 100, 101, 99]])->assertSessionHasErrors();
        $this->actingAs(User::factory()->create())->put('/admin/roles/order', ['order' => [4, 1, 3, 2, 100, 101, 99]])->assertForbidden();

        $this->assertSame([1, 2, 100, 3, 101, 4, 99], $this->order());
    }

    public function test_a_new_role_starts_above_pilot(): void
    {
        $this->actingAs($this->lead())->post('/admin/roles', ['name' => 'Event Staff']);

        $this->assertSame([1, 2, 100, 3, 101, 4, Role::findByName('Event Staff')->id, 99], $this->order());
    }

    /** @return array<int, int> */
    private function order(): array
    {
        return Role::orderBy('position')->pluck('id')->all();
    }

    public function test_only_unused_custom_roles_can_be_deleted(): void
    {
        $this->actingAs($this->lead());
        $role = Role::create(['name' => 'Event Staff']);
        $user = User::factory()->create()->assignRole($role);

        $this->delete('/admin/roles/4')->assertSessionHas('error');
        $this->delete("/admin/roles/{$role->id}")->assertSessionHas('error');
        $user->removeRole($role);
        $this->delete("/admin/roles/{$role->id}")->assertSessionHas('success');

        $this->assertNotNull(Role::find(4));
        $this->assertNull(Role::find($role->id));
    }

    public function test_invalid_roles_are_rejected(): void
    {
        $this->actingAs($this->lead())
            ->post('/admin/roles', ['name' => 'VATSIM Member', 'discord_role_ids' => "123456789012345678\nabc", 'attributes' => [99999]])
            ->assertSessionHasErrors(['name', 'discord_role_ids.1', 'attributes.0']);
        $this->followingRedirects()->from('/admin/roles/create')->post('/admin/roles', ['name' => 'Fine', 'discord_role_ids' => 'abc'])
            ->assertSee('(&quot;abc&quot; is not)', false);
    }

    public function test_an_attribute_added_by_a_migration_goes_to_lead_developer_and_the_named_roles(): void
    {
        Attributes::add('manage events', 'OzPAX', 'Manage events', ['OzBays: PAC Maintainer']);

        $this->assertTrue(Role::findByName('Lead Developer')->hasPermissionTo('manage events'));
        $this->assertTrue(Role::findByName('OzBays: PAC Maintainer')->hasPermissionTo('manage events'));
        $this->assertFalse(Role::findByName('Developer')->hasPermissionTo('manage events'));
        $this->actingAs($this->lead())->get('/admin/roles/create')->assertSee('OzPAX attributes')->assertSee('manage events');
    }

    private function lead(): User
    {
        return User::factory()->create()->assignRole('Lead Developer');
    }

    private function staff(array $attributes): User
    {
        $role = Role::create(['name' => 'Staff'])->givePermissionTo($attributes);

        return User::factory()->create()->assignRole($role);
    }

    private function attribute(string $name): int
    {
        return Permission::findByName($name)->id;
    }
}
