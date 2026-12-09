<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Branded password-reset email (customers and staff). Sent from a queued notification. */
class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reset your LinCare password');
    }

    public function content(): Content
    {
        $data = [
            'name' => str($this->user->name)->before(' ')->toString(),
            'email' => $this->user->email,
            'url' => $this->url,
            'expires' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
        ];

        return new Content(view: 'emails.password-reset', text: 'emails.password-reset-text', with: $data);
    }
}
