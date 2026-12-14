<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\SiteAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OzServerAttributesTest extends TestCase
{
    use RefreshDatabase;

    private const CONSOLE = ['edit division info', 'send console messages', 'view all event controllers', 'view console'];

    public function test_the_console_attributes_belong_to_ozserver_and_developers_keep_their_access(): void
    {
        $this->assertSame(self::CONSOLE, Permission::where('site', 'ozserver')->orderBy('name')->pluck('name')->all());
        $this->assertSame(['OzServer'], Permission::where('site', 'ozserver')->distinct()->pluck('group')->all());
        $this->assertTrue(Role::findByName('Developer')->hasAllPermissions(self::CONSOLE));
        $this->assertTrue(Role::findByName('Lead Developer')->hasAllPermissions(self::CONSOLE));
    }

    public function test_a_new_role_can_be_given_view_only(): void
    {
        $lead = User::factory()->create()->assignRole('Lead Developer');
        $view = Permission::findByName('view console');

        $this->actingAs($lead)->get('/admin/roles/create')->assertOk()->assertSee('OzServer attributes')->assertSee('view console');
        $this->post('/admin/roles', ['name' => 'Console Viewer', 'attributes' => [$view->id]])->assertSessionHasNoErrors();

        $viewer = User::factory()->create()->assignRole('Console Viewer');
        $sent = fn (Site $site) => (new SiteAccount($site))->make($viewer->fresh())['attributes'];

        $this->assertSame(['view console'], $sent($this->site('ozserver')));
        $this->assertSame([], $sent($this->site('ozbays'))); // other sites are not told
    }

    private function site(string $key): Site
    {
        return new Site(['key' => $key, 'name' => $key]); // only its key is needed here
    }
}
