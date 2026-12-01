<?php

namespace App\Mail;

use App\Models\Email;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class StaffEmail extends Mailable
{
    public function __construct(public Email $email, public User $user, public bool $test = false, public bool $preview = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->test ? '[Test] ' : '').$this->email->subject);
    }

    public function headers(): Headers
    {
        $url = $this->unsubscribeUrl();

        return new Headers(text: $url === null ? [] : [
            'List-Unsubscribe' => "<{$url}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.staff', text: 'mail.staff-text', with: [
            'firstName' => $this->user->fname ?: 'there',
            'html' => new HtmlString(Str::markdown($this->email->body, ['html_input' => 'strip', 'allow_unsafe_links' => false])),
            'text' => $this->email->body,
            'unsubscribeUrl' => $this->unsubscribeUrl(),
            'preview' => $this->preview,
        ]);
    }

    /** Not for essential emails, which cannot be turned off, or tests, which would unsubscribe the sender. */
    private function unsubscribeUrl(): ?string
    {
        return match (true) {
            $this->email->essential => null,
            $this->test || $this->preview => route('profile.show'),
            default => URL::signedRoute('email.unsubscribe', ['user' => $this->user->id]),
        };
    }
}
