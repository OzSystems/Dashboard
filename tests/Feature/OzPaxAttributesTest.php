<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\SiteAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OzPaxAttributesTest extends TestCase
{
    use RefreshDatabase;

    private const EXPLORE = 'OzPAX Live Map: Explore Passengers';

    private const DECISIONS = 'OzPAX Console: View Passenger Decisions';

    private const REPORTS = 'OzPAX Console: View Reports';

    private const ADMIN = 'OzPAX Console: Admin';

    public function test_ozpax_has_one_attribute_per_thing_it_opens_and_the_old_one_is_gone(): void
    {
        $this->assertSame(
            [self::ADMIN, self::DECISIONS, self::REPORTS, self::EXPLORE],
            Permission::where('site', 'ozpax')->orderBy('name')->pluck('name')->all()
        );
        $this->assertSame(['OzPAX'], Permission::where('site', 'ozpax')->distinct()->pluck('group')->all());
        $this->assertFalse(Permission::where('name', 'view passenger console')->exists());
    }

    public function test_developers_keep_their_access_and_admin_stays_with_lead_developers(): void
    {
        $this->assertTrue(Role::findByName('Lead Developer')->hasAllPermissions([self::EXPLORE, self::DECISIONS, self::REPORTS, self::ADMIN]));
        $this->assertTrue(Role::findByName('Developer')->hasAllPermissions([self::EXPLORE, self::DECISIONS, self::REPORTS]));
        $this->assertFalse(Role::findByName('Developer')->hasPermissionTo(self::ADMIN));
    }

    public function test_only_ozpax_is_told(): void
    {
        $developer = User::factory()->create()->assignRole('Developer');
        $sent = fn (string $key) => (new SiteAccount(new Site(['key' => $key, 'name' => $key])))->make($developer->fresh())['attributes'];

        $this->assertEqualsCanonicalizing([self::EXPLORE, self::DECISIONS, self::REPORTS], $sent('ozpax'));
        $this->assertNotContains(self::DECISIONS, $sent('ozserver'));
    }
}
