<?php

namespace Tests\Feature;

use App\Jobs\SendStaffEmail;
use App\Mail\StaffEmail;
use App\Models\Email;
use App\Models\EmailRecipient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

class EmailTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lead = User::factory()->create(['fname' => 'Leader', 'gdpr_subscribed_emails' => false])->assignRole('Lead Developer');
    }

    public function test_only_people_with_the_attribute_can_use_it(): void
    {
        $email = $this->email();
        $this->actingAs(User::factory()->create());

        foreach (['/admin/emails', '/admin/emails/create', "/admin/emails/{$email->id}/edit", "/admin/emails/{$email->id}/preview"] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post("/admin/emails/{$email->id}/send", ['count' => 0])->assertForbidden();
        $this->post("/admin/emails/{$email->id}/test", ['address' => 'a@example.org'])->assertForbidden();
        $this->post('/admin/emails', [])->assertForbidden();
    }

    public function test_a_draft_is_written_changed_and_deleted(): void
    {
        $this->actingAs($this->lead)->get('/admin/emails/create')->assertOk();
        $this->post('/admin/emails', ['subject' => 'News', 'body' => 'Hi', 'audience' => 'roles', 'roles' => [2, 3]])->assertSessionHas('success');

        $email = Email::sole();
        $this->assertSame([2, 3], $email->role_ids);
        $this->put("/admin/emails/{$email->id}", ['subject' => 'Newer', 'body' => 'Hi', 'audience' => 'all', 'essential' => 1])->assertSessionHas('success');
        $this->assertNull($email->fresh()->role_ids);
        $this->assertTrue($email->fresh()->essential);
        $this->get('/admin/emails')->assertSee('Newer')->assertSee('Draft');

        $this->delete("/admin/emails/{$email->id}");
        $this->assertSame(0, Email::count());
    }

    public function test_bad_drafts_are_refused(): void
    {
        $this->actingAs($this->lead)->post('/admin/emails', ['subject' => "Hi\r\nBcc: x@y.z", 'body' => '', 'audience' => 'roles'])
            ->assertSessionHasErrors(['subject', 'body', 'roles']);
    }

    public function test_the_email_has_the_banner_greeting_content_and_footer(): void
    {
        $user = User::factory()->create(['fname' => 'Jane <b>']);
        $mail = new StaffEmail($this->email(['body' => "**Bold** news <script>alert(1)</script>\n\n[bad](javascript:alert(1))"]), $user, preview: true);

        $html = $mail->render();
        $this->assertStringContainsString('email-banner.png', $html);
        $this->assertStringContainsString('Hello Jane &lt;b&gt;,', $html);
        $this->assertStringContainsString('<strong>Bold</strong>', $html);
        $this->assertStringContainsString('Unsubscribe', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->actingAs($this->lead)->get("/admin/emails/{$this->email()->id}/preview")->assertOk()->assertSee('Hello Leader,');
    }

    public function test_a_test_goes_to_any_address_and_nobody_else(): void
    {
        Mail::fake();
        User::factory()->create(['gdpr_subscribed_emails' => true]);
        $email = $this->email();

        $this->actingAs($this->lead)->post("/admin/emails/{$email->id}/test", ['address' => 'anyone@example.org'])->assertSessionHas('success');

        Mail::assertSentCount(1);
        Mail::assertSent(StaffEmail::class, fn (StaffEmail $mail) => $mail->hasTo('anyone@example.org') && $mail->envelope()->subject === '[Test] News');
        $this->assertFalse($email->fresh()->isSent());
        $this->post("/admin/emails/{$email->id}/test", ['address' => 'nonsense'])->assertSessionHasErrors('address');
    }

    public function test_a_failed_test_is_explained(): void
    {
        Mail::shouldReceive('to->send')->andThrow(new RuntimeException('no server'));

        $this->actingAs($this->lead)->post("/admin/emails/{$this->email()->id}/test", ['address' => 'a@example.org'])->assertSessionHas('error');
    }

    public function test_it_goes_to_active_subscribed_people_with_an_address(): void
    {
        $yes = User::factory()->create(['gdpr_subscribed_emails' => true]);
        User::factory()->create(['gdpr_subscribed_emails' => false]);
        User::factory()->create(['gdpr_subscribed_emails' => true, 'email' => null]);
        User::factory()->create(['gdpr_subscribed_emails' => true, 'email' => 'no-reply@ganderoceanic.ca']);
        User::factory()->create(['gdpr_subscribed_emails' => true, 'deleted' => true]);
        User::factory()->create(['gdpr_subscribed_emails' => true])->forceFill(['suspended_at' => now()])->save();

        $this->assertSame([$yes->id], $this->email()->sendable()->pluck('id')->all());
        $this->assertSame(3, $this->email(['essential' => true])->sendable()->count()); // with the lead and the unsubscribed
    }

    public function test_it_can_go_to_selected_roles_once_each(): void
    {
        $both = User::factory()->create(['gdpr_subscribed_emails' => true])->assignRole('Maintainer', 'Contributor');
        User::factory()->create(['gdpr_subscribed_emails' => true]);

        $this->assertSame([$both->id], $this->email(['role_ids' => [2, 3]])->sendable()->pluck('id')->all());
    }

    public function test_sending_reaches_everyone_once(): void
    {
        Mail::fake();
        $users = User::factory()->count(3)->create(['gdpr_subscribed_emails' => true]);
        $email = $this->email();

        $this->actingAs($this->lead)->post("/admin/emails/{$email->id}/send", ['count' => 3])->assertSessionHas('success');

        Mail::assertSentCount(3);
        $users->each(fn ($user) => Mail::assertSent(StaffEmail::class, fn (StaffEmail $mail) => $mail->hasTo($user->email) && $mail->user->is($user)));
        $this->assertSame('Sent', $email->fresh()->status());
        $this->get("/admin/emails/{$email->id}/edit")->assertOk()->assertSee('Sent');

        $this->post("/admin/emails/{$email->id}/send", ['count' => 3])->assertForbidden();
        $this->put("/admin/emails/{$email->id}", ['subject' => 'x', 'body' => 'y', 'audience' => 'all'])->assertForbidden();
        $this->delete("/admin/emails/{$email->id}")->assertForbidden();
        SendStaffEmail::dispatchSync(EmailRecipient::first());
        Mail::assertSentCount(3);
    }

    public function test_nothing_is_sent_if_the_number_of_people_has_changed(): void
    {
        Queue::fake();
        User::factory()->count(2)->create(['gdpr_subscribed_emails' => true]);
        $email = $this->email();

        $this->actingAs($this->lead)->post("/admin/emails/{$email->id}/send", ['count' => 1])->assertSessionHas('error');

        Queue::assertNothingPushed();
        $this->assertFalse($email->fresh()->isSent());
    }

    public function test_someone_who_unsubscribes_before_it_reaches_them_is_skipped(): void
    {
        Mail::fake();
        Queue::fake();
        $user = User::factory()->create(['gdpr_subscribed_emails' => true]);
        $email = $this->email();
        $this->actingAs($this->lead)->post("/admin/emails/{$email->id}/send", ['count' => 1]);
        $user->update(['gdpr_subscribed_emails' => false]);

        (new SendStaffEmail(EmailRecipient::sole()))->handle();

        Mail::assertNothingSent();
        $this->assertSame('skipped', EmailRecipient::sole()->status);
    }

    public function test_unsubscribing_works_from_the_link_without_signing_in(): void
    {
        $user = User::factory()->create(['gdpr_subscribed_emails' => true]);
        $url = URL::signedRoute('email.unsubscribe', ['user' => $user->id]);

        $this->get("/email/unsubscribe/{$user->id}")->assertForbidden();
        $this->post("/email/unsubscribe/{$user->id}")->assertForbidden();
        $this->get($url)->assertOk()->assertSee('Unsubscribe?');
        $this->assertTrue($user->fresh()->gdpr_subscribed_emails); // opening the link is not enough

        $this->post($url)->assertRedirect($url);
        $this->assertFalse($user->fresh()->gdpr_subscribed_emails);
        $this->get($url)->assertSee('You are unsubscribed');
    }

    public function test_a_real_message_embeds_the_banner_and_can_be_unsubscribed_from(): void
    {
        config(['mail.default' => 'array']);
        $user = User::factory()->create();
        Mail::to($user->email)->send(new StaffEmail($this->email(), $user));

        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertStringContainsString('cid:', $message->getHtmlBody());
        $this->assertCount(1, $message->getAttachments());
        $this->assertStringContainsString('/email/unsubscribe/', $message->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
        $this->assertStringContainsString('Hello '.$user->fname, $message->getTextBody());
    }

    public function test_essential_emails_have_no_unsubscribe_link(): void
    {
        $html = (new StaffEmail($this->email(['essential' => true]), $this->lead, preview: true))->render();

        $this->assertStringNotContainsString('Unsubscribe', $html);
    }

    private function email(array $changes = []): Email
    {
        return Email::create($changes + ['subject' => 'News', 'body' => 'Some **news**.', 'created_by' => $this->lead->id, 'essential' => false]);
    }
}
