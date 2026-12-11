<?php

namespace App\Console\Commands;

use App\Mail\PasswordResetMail;
use App\Mail\WelcomeMail;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends the branded emails immediately (not queued) to check the mail setup. */
class SendTestMail extends Command
{
    protected $signature = 'lincare:mail-test {email : Address to send the test emails to}';

    protected $description = 'Send the branded welcome, password-reset and account-activation emails to an address to verify email delivery';

    public function handle(): int
    {
        $email = $this->argument('email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        // An unsaved user just for rendering the templates.
        $user = new User(['name' => 'Test Customer', 'email' => $email]);

        $mailer = config('mail.default');
        $this->line('Mailer: '.$mailer.($mailer === 'smtp' ? ' via '.config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port') : ''));
        $this->line('From:   '.config('mail.from.address'));

        try {
            Mail::to($email)->sendNow(new WelcomeMail($user));
            $this->info('✓ Welcome email sent');
            Mail::to($email)->sendNow(new PasswordResetMail($user, route('password.reset', ['token' => 'test-token', 'email' => $email])));
            $this->info('✓ Password-reset email sent (the link in it is a dummy)');
            Mail::to($email)->sendNow(new \App\Mail\AccountActivationMail($user, route('verification.notice'), User::activationLinkHours()));
            $this->info('✓ Account-activation email sent (the link in it opens the activation page)');
        } catch (Throwable $e) {
            $this->error('Sending failed: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
