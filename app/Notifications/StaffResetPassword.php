<?php

namespace App\Notifications;

use App\Mail\PasswordResetMail;
use Filament\Auth\Notifications\ResetPassword as FilamentResetPassword;

/**
 * Admin-panel password reset (Filament). Bound in AppServiceProvider so
 * Filament's reset flow sends the same branded email, with Filament's own link.
 */
class StaffResetPassword extends FilamentResetPassword
{
    public function toMail($notifiable): PasswordResetMail
    {
        return (new PasswordResetMail($notifiable, $this->resetUrl($notifiable)))->to($notifiable->email);
    }
}
