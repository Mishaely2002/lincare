<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Thank you for opening an account" email, queued so registration stays fast. */
class WelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [30, 120, 600];

    public function __construct(public User $user)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Karibu! Thank you for joining LinCare Supermarket');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.welcome', text: 'emails.welcome-text', with: [
            'name' => str($this->user->name)->before(' ')->toString(),
            'email' => $this->user->email,
        ]);
    }
}
