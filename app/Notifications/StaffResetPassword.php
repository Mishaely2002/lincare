<?php

namespace App\Notifications;

use App\Mail\PasswordResetMail;
use Filament\Auth\Notifications\ResetPassword as FilamentResetPassword;

class StaffResetPassword extends FilamentResetPassword
{
    public function toMail($notifiable): PasswordResetMail
    {
        return (new PasswordResetMail($notifiable, $this->resetUrl($notifiable)))->to($notifiable->email);
    }
}
