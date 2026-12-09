<?php

namespace App\Notifications;

use App\Mail\PasswordResetMail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Storefront password reset: branded email, queued so the form responds instantly. */
class CustomerResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 60, 300];

    public function toMail($notifiable): PasswordResetMail
    {
        return (new PasswordResetMail($notifiable, $this->resetUrl($notifiable)))->to($notifiable->email);
    }
}
