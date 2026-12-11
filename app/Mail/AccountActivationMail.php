<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Branded "activate your account" email with a signed, expiring link. */
class AccountActivationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public string $url, public int $hours) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Activate your LinCare account');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.account-activation', text: 'emails.account-activation-text', with: [
            'name' => str($this->user->name)->before(' ')->toString(),
            'email' => $this->user->email,
            'url' => $this->url,
            'hours' => $this->hours,
        ]);
    }
}
