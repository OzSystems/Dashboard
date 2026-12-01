<?php

namespace App\Jobs;

use App\Mail\StaffEmail;
use App\Models\EmailRecipient;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends one email to one person. */
class SendStaffEmail implements ShouldQueue
{
    use Queueable;

    public int $maxExceptions = 3;

    public int $backoff = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public EmailRecipient $recipient) {}

    public function middleware(): array
    {
        return [new RateLimited('staff-emails')];
    }

    /** Waiting for the rate limit does not count as a failed attempt. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(): void
    {
        $this->recipient->refresh();

        if ($this->recipient->status !== EmailRecipient::WAITING) {
            return;
        }

        $email = $this->recipient->email;

        // They may have unsubscribed or been suspended since it was sent off
        $user = $email->sendable()->whereKey($this->recipient->user_id)->first();

        if ($user !== null) {
            Mail::to($user->email)->send(new StaffEmail($email, $user));
        }

        $this->recipient->update(['status' => $user === null ? EmailRecipient::SKIPPED : EmailRecipient::SENT]);
    }

    public function failed(?Throwable $e): void
    {
        $this->recipient->update(['status' => EmailRecipient::FAILED]);
    }
}
