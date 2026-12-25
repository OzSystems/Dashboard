<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\SiteAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DivisionsTest extends TestCase
{
    use RefreshDatabase;

    private const PAC_MAINTAINER = 'OzBays: PAC Maintainer';

    private const US_MAINTAINER = 'OzBays: US Maintainer';

    private const US_CONTRIBUTOR = 'OzBays: US Contributor';

    public function test_the_migration_keeps_members_and_makes_the_us_roles_to_match(): void
    {
        $migration = require database_path('migrations/2026_12_25_010000_add_divisions_to_roles.php');
        $migration->down();
        $this->assertFalse(Role::where('name', self::US_MAINTAINER)->exists());

        $user = User::factory()->create()->assignRole('Maintainer');
        Role::findByName('Maintainer')->givePermissionTo('import airports');
        Role::findByName('Maintainer')->update(['discord_role_ids' => ['510']]);
        $migration->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue($user->fresh()->hasRole(self::PAC_MAINTAINER));
        $this->assertFalse(Role::where('name', 'Maintainer')->exists());
        [$pac, $us] = [Role::findByName(self::PAC_MAINTAINER), Role::findByName(self::US_MAINTAINER)];
        $this->assertSame([['PAC'], ['USA']], [$pac->divisions, $us->divisions]);
        $this->assertSame([['510'], null], [$pac->discord_role_ids, $us->discord_role_ids]);
        $this->assertTrue($us->hasPermissionTo('import airports'));
        $this->assertEqualsCanonicalizing($pac->permissions->pluck('name')->all(), $us->permissions->pluck('name')->all());
        $this->assertSame(['PAC', 'USA'], Role::findByName('Developer')->divisions);
        $this->assertTrue(Role::findByName('Developer')->hasPermissionTo('view data'));
    }

    public function test_each_role_only_counts_in_its_own_divisions(): void
    {
        $user = User::factory()->create()->assignRole(self::PAC_MAINTAINER, self::US_CONTRIBUTOR);

        $this->assertSame([
            'PAC' => ['approve changes', 'review applications', 'update status', 'view data'],
            'USA' => ['view data'],
        ], $this->sent('ozbays', $user)['divisions']);
    }

    public function test_lead_developers_have_every_division_and_others_only_those_ticked(): void
    {
        $lead = $this->sent('ozbays', $this->lead())['divisions'];
        $this->assertSame(['PAC', 'USA'], array_keys($lead));
        $this->assertContains('delete airports', $lead['USA']);

        $none = Role::create(['name' => 'Nowhere'])->givePermissionTo('view data', 'manage news');
        $sent = $this->sent('ozbays', User::factory()->create()->assignRole($none));
        $this->assertSame([], $sent['divisions']);
        $this->assertSame(['manage news', 'view data'], $sent['attributes']);

        $suspended = User::factory()->create()->assignRole(self::US_MAINTAINER);
        $suspended->forceFill(['suspended_at' => now()])->save();
        $this->assertSame([], $this->sent('ozbays', $suspended)['divisions']);
    }

    public function test_sites_without_divisions_are_not_sent_any(): void
    {
        $this->assertArrayNotHasKey('divisions', $this->sent('ozpax', $this->lead()));
    }

    public function test_only_lead_developers_choose_divisions(): void
    {
        $role = tap(Role::create(['name' => 'Writers']), fn (Role $role) => $role->forceFill(['divisions' => ['PAC']])->save());
        $save = ['name' => 'Writers', 'divisions' => ['PAC', 'USA']];

        $manager = User::factory()->create()->assignRole(Role::create(['name' => 'Manager'])->givePermissionTo('manage roles'));
        $this->actingAs($manager)->put("/admin/roles/{$role->id}", $save)->assertSessionHas('success');
        $this->assertSame(['PAC'], $role->fresh()->divisions);

        $this->actingAs($this->lead())->put("/admin/roles/{$role->id}", $save)->assertSessionHas('success');
        $this->assertSame(['PAC', 'USA'], $role->fresh()->divisions);
        $this->put("/admin/roles/{$role->id}", ['name' => 'Writers', 'divisions' => ['EUR']])->assertSessionHasErrors('divisions.0');
        $this->get("/admin/roles/{$role->id}/edit")->assertOk()->assertSee('United States')->assertSee('(By division)');
        $this->get('/admin/roles')->assertOk()->assertSee('PAC, USA');
        $this->put("/admin/roles/{$role->id}", ['name' => 'Writers'])->assertSessionHas('success');
        $this->assertNull($role->fresh()->divisions);
    }

    public function test_nobody_can_give_out_access_to_a_division_they_do_not_have(): void
    {
        $staff = Role::create(['name' => 'Staff'])->givePermissionTo('edit user data', 'view user data', 'manage roles');
        $user = User::factory()->create()->assignRole($staff, self::PAC_MAINTAINER, self::US_CONTRIBUTOR);
        $someone = User::factory()->create();
        [$pac, $us, $contributor] = array_map(fn ($name) => Role::findByName($name), [self::PAC_MAINTAINER, self::US_MAINTAINER, self::US_CONTRIBUTOR]);

        $this->actingAs($user)->post("/admin/users/{$someone->id}/roles", ['role' => $us->id])->assertForbidden();
        $this->get("/admin/users/{$someone->id}")->assertOk()->assertSee(self::PAC_MAINTAINER)->assertDontSee(self::US_MAINTAINER);
        $this->post("/admin/users/{$someone->id}/roles", ['role' => $pac->id])->assertSessionHas('success');
        $this->get("/admin/roles/{$us->id}/edit")->assertForbidden();

        // They have "update status", but only in PAC
        $attributes = [...$contributor->permissions->pluck('id'), Permission::findByName('update status')->id];
        $this->put("/admin/roles/{$contributor->id}", ['name' => self::US_CONTRIBUTOR, 'attributes' => $attributes])->assertForbidden();
        $this->assertFalse($contributor->fresh()->hasPermissionTo('update status'));
    }

    private function lead(): User
    {
        return User::factory()->create()->assignRole('Lead Developer');
    }

    /** What a site gets about them. */
    private function sent(string $key, User $user): array
    {
        $site = Site::firstOrCreate(['key' => $key], ['name' => $key, 'client_id' => (string) Str::uuid()]);

        return json_decode(json_encode((new SiteAccount($site))->make($user->fresh())), true);
    }
}
