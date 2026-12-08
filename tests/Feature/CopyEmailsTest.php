<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CopyEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_lead_developer_sees_the_buttons_and_gets_the_addresses(): void
    {
        $staff = User::factory()->create()->givePermissionTo('view users');
        $lead = User::factory()->create()->assignRole('Lead Developer');

        $this->actingAs($staff)->get('/admin/users')->assertOk()->assertDontSee('Copy all emails')->assertDontSee('Copy emails (emails on)');
        foreach (['subscribed', 'all'] as $who) {
            $this->getJson("/admin/users/emails?who={$who}")->assertForbidden();
        }

        $this->actingAs($lead)->get('/admin/users')->assertOk()->assertSee('Copy all emails')->assertSee('Copy emails (emails on)');
        $this->getJson('/admin/users/emails?who=all')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/admin/users/emails')->assertUnprocessable();
        $this->getJson('/admin/users/emails?who=everyone')->assertUnprocessable();
    }

    public function test_emails_on_copies_only_active_people_who_have_them_on_once(): void
    {
        $lead = $this->lead();
        $this->people();

        $this->assertSame(['on@example.org'], $this->copy($lead, 'subscribed'));
    }

    public function test_all_copies_every_active_account_including_people_with_emails_off(): void
    {
        $lead = $this->lead();
        $this->people();

        $this->assertSame(['lead@example.org', 'off@example.org', 'on@example.org'], $this->copy($lead, 'all'));
    }

    public function test_new_accounts_start_with_emails_on_and_existing_ones_keep_their_choice(): void
    {
        $this->assertTrue((new User)->gdpr_subscribed_emails);

        DB::table('users')->insert(['id' => 1300001, 'fname' => 'New', 'lname' => 'Person', 'email' => 'new@example.org']);
        $this->assertSame(1, (int) DB::table('users')->where('id', 1300001)->value('gdpr_subscribed_emails'));

        $off = User::factory()->create(['gdpr_subscribed_emails' => false]);
        $this->assertFalse($off->fresh()->gdpr_subscribed_emails);
    }

    public function test_the_old_email_feature_is_gone(): void
    {
        $this->assertFalse(Schema::hasTable('emails'));
        $this->assertFalse(Schema::hasTable('email_recipients'));
        $this->assertFalse(Permission::where('name', 'send emails')->exists());
        $this->actingAs($this->lead())->get('/admin/emails')->assertNotFound();
    }

    private function lead(): User
    {
        return User::factory()->create(['gdpr_subscribed_emails' => false, 'email' => 'lead@example.org'])->assignRole('Lead Developer');
    }

    /** One person with emails on (twice, in different case), one with them off, and several who are never copied. */
    private function people(): void
    {
        User::factory()->create(['gdpr_subscribed_emails' => true, 'email' => 'on@example.org']);
        User::factory()->create(['gdpr_subscribed_emails' => true, 'email' => 'ON@example.org']);
        User::factory()->create(['gdpr_subscribed_emails' => false, 'email' => 'off@example.org']);
        User::factory()->create(['gdpr_subscribed_emails' => true, 'email' => null]);
        User::factory()->create(['gdpr_subscribed_emails' => true, 'email' => 'no-reply@ganderoceanic.ca']);
        User::factory()->create(['gdpr_subscribed_emails' => true, 'email' => 'not an address']);
        User::factory()->create(['gdpr_subscribed_emails' => true, 'email' => 'deleted@example.org', 'deleted' => true]);
        User::factory()->create(['gdpr_subscribed_emails' => true, 'email' => 'suspended@example.org'])->forceFill(['suspended_at' => now()])->save();
    }

    /** @return list<string> lower-cased and sorted, as the order follows the random CIDs */
    private function copy(User $lead, string $who): array
    {
        $emails = array_map('strtolower', $this->actingAs($lead)->getJson("/admin/users/emails?who={$who}")->assertOk()->json('emails'));
        sort($emails);

        return $emails;
    }
}
