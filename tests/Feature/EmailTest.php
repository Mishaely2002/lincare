<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Mail\WelcomeMail;
use App\Models\SearchTerm;
use App\Models\User;
use App\Notifications\CustomerResetPassword;
use App\Notifications\StaffResetPassword;
use App\Support\Access;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailTest extends TestCase
{
    public function test_registration_emails_an_activation_link_and_the_welcome_email_follows_activation(): void
    {
        Mail::fake();

        $this->post(route('register'), [
            'name' => 'Asha Mohamed', 'email' => 'asha@example.com', 'phone' => '0712 345 678',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'asha@example.com')->firstOrFail();
        Mail::assertSent(\App\Mail\AccountActivationMail::class, function ($m) use ($user) {
            $html = $m->render();

            return $m->hasTo('asha@example.com') && str_contains($html, 'Activate my account')
                && str_contains($html, e(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)])));
        });
        Mail::assertNotQueued(WelcomeMail::class);

        $this->get($user->activationUrl());
        Mail::assertQueued(WelcomeMail::class, fn (WelcomeMail $m) => $m->hasTo('asha@example.com'));
    }

    public function test_welcome_email_content_is_branded(): void
    {
        $html = (new WelcomeMail(new User(['name' => 'Asha Mohamed', 'email' => 'asha@example.com'])))->render();

        $this->assertStringContainsString('Asante, Asha!', $html);
        // Logo is embedded in the email itself (inline data in previews, an attached CID image when sent).
        $this->assertMatchesRegularExpression('/<img src="(data:image\/png;base64,|cid:)[^"]+"[^>]*alt="LinCare Supermarket"/', $html);
        $this->assertStringContainsString('#0500FE', $html);
        $this->assertStringContainsString(route('shop.home'), $html);
    }

    public function test_forgot_password_sends_branded_reset_email_with_working_link(): void
    {
        Notification::fake();
        $user = $this->userWithRole(Access::CUSTOMER, ['email' => 'juma@example.com']);

        $this->post(route('password.email'), ['email' => 'juma@example.com'])->assertSessionHas('status');

        Notification::assertSentTo($user, CustomerResetPassword::class, function (CustomerResetPassword $n) use ($user) {
            $mail = $n->toMail($user);
            $html = $mail->render();
            $this->assertInstanceOf(PasswordResetMail::class, $mail);
            $this->assertTrue($mail->hasTo('juma@example.com'));
            $this->assertStringContainsString('reset-password/'.$n->token, $html);
            $this->assertStringContainsString('Reset my password', $html);

            // The link in the email actually resets the password.
            $this->post(route('password.update'), [
                'token' => $n->token, 'email' => 'juma@example.com',
                'password' => 'newpass123', 'password_confirmation' => 'newpass123',
            ])->assertRedirect(route('login'));
            $this->assertTrue(\Illuminate\Support\Facades\Hash::check('newpass123', $user->fresh()->password));

            return true;
        });
    }

    public function test_unknown_email_gets_the_same_response_and_no_email(): void
    {
        Notification::fake();
        $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertSessionHas('status');
        Notification::assertNothingSent();
    }

    public function test_admin_panel_reset_uses_the_branded_email(): void
    {
        $notification = app(\Filament\Auth\Notifications\ResetPassword::class, ['token' => 'abc']);
        $notification->url = 'https://example.test/admin/password-reset/reset?token=abc';
        $this->assertInstanceOf(StaffResetPassword::class, $notification);

        $staff = $this->userWithRole(Access::SUPER_ADMIN);
        $mail = $notification->toMail($staff);
        $this->assertInstanceOf(PasswordResetMail::class, $mail);
        $this->assertStringContainsString('admin/password-reset/reset?token=abc', $mail->render());
    }

    public function test_search_terms_are_recorded_for_insights(): void
    {
        $this->get(route('shop.catalogue', ['q' => 'Mchele  ']))->assertOk();
        $this->get(route('shop.catalogue', ['q' => 'mchele']))->assertOk();

        $term = SearchTerm::where('term', 'mchele')->firstOrFail();
        $this->assertSame(2, $term->searches);
        $this->assertSame(2, $term->zero_result_searches);

        $this->actingAs($this->userWithRole(Access::PRODUCT_MANAGER))->get('/admin/search-terms')->assertOk();
        $this->actingAs($this->userWithRole(Access::INVENTORY_MANAGER))->get('/admin/search-terms')->assertForbidden();
    }
}
