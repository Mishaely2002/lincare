<?php

namespace Tests\Feature;

use App\Models\CustomerAddress;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Support\Access;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    public function test_landing_page_and_supermarket_render_with_brand_logo(): void
    {
        $this->get('/')->assertOk()->assertSee('Your One-Stop Convenience Hub')->assertSee('images/images.png');
        $this->get(route('shop.home'))->assertOk()->assertSee('images/images.png');
    }

    public function test_customers_see_only_published_products(): void
    {
        $published = Product::factory()->published()->withStock(4)->create(['name' => 'Visible Item', 'price' => 12500]);
        $draft = Product::factory()->create(['name' => 'Hidden Draft']);
        $archived = Product::factory()->create(['name' => 'Hidden Archived', 'status' => 'archived']);

        $this->get(route('shop.catalogue'))->assertOk()
            ->assertSee('Visible Item')->assertSee('TSh 12,500')
            ->assertDontSee('Hidden Draft')->assertDontSee('Hidden Archived');

        $this->get(route('shop.product', $published->slug))->assertOk();
        $this->get(route('shop.product', $draft->slug))->assertNotFound();
        $this->get(route('shop.product', $archived->slug))->assertNotFound();
    }

    public function test_homepage_shows_admin_configured_promotions_only_when_current(): void
    {
        Promotion::create(['title' => 'Weekend offer', 'is_active' => true]);
        Promotion::create(['title' => 'Expired offer', 'is_active' => true, 'ends_at' => now()->subDay()]);

        $this->get(route('shop.home'))->assertSee('Weekend offer')->assertDontSee('Expired offer');
    }

    private function register(string $email, string $password = 'password123'): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('register'), [
            'name' => 'Asha Mohamed', 'email' => $email, 'phone' => '0712 345 678',
            'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    public function test_registration_creates_an_inactive_customer_and_emails_an_activation_link(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $this->register('asha@example.com')->assertRedirect(route('verification.notice'))
            ->assertSessionHas('activation_email', 'asha@example.com');
        $this->assertGuest();
        $this->get(route('verification.notice'))->assertOk()->assertSee('Check your email')->assertSee('asha@example.com');

        $user = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole(Access::CUSTOMER));
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertFalse($user->canAccessPanel(\Filament\Facades\Filament::getPanel('admin')));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\AccountActivationMail::class, fn ($m) => $m->hasTo('asha@example.com'));
    }

    public function test_customers_cannot_sign_in_before_activating_and_the_link_activates_the_account(): void
    {
        $this->register('asha@example.com');

        // Right password, not activated: refused, with the option to resend the link.
        $this->post(route('login'), ['email' => 'asha@example.com', 'password' => 'password123'])
            ->assertSessionHasErrors('email')->assertSessionHas('activation_email', 'asha@example.com');
        $this->assertGuest();
        $this->get(route('login'))->assertSee('Resend activation link');

        // Wrong password: the usual message only (does not reveal that the account exists).
        $this->post(route('login'), ['email' => 'asha@example.com', 'password' => 'wrong-pass1'])
            ->assertSessionHasErrors('email')->assertSessionMissing('activation_email');

        $user = User::where('email', 'asha@example.com')->firstOrFail();
        $this->get($user->activationUrl())->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $this->post(route('login'), ['email' => 'asha@example.com', 'password' => 'password123'])->assertRedirect();
        $this->assertAuthenticatedAs($user);

        // Opening the link again later is harmless.
        auth()->logout();
        $this->get($user->activationUrl())->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your account is already active. Please sign in.');
    }

    public function test_tampered_and_expired_activation_links_are_refused_kindly(): void
    {
        $this->register('asha@example.com');
        $user = User::where('email', 'asha@example.com')->firstOrFail();

        $this->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1('someone@else.test')]))
            ->assertRedirect(route('verification.notice'))->assertSessionHas('warning');
        $this->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))   // unsigned
            ->assertRedirect(route('verification.notice'))->assertSessionHas('warning');

        $url = $user->activationUrl();
        $this->travel(User::activationLinkHours() + 1)->hours();
        $this->get($url)->assertRedirect(route('verification.notice'))->assertSessionHas('warning');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_activation_link_can_be_resent_without_revealing_accounts(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->register('asha@example.com');
        \Illuminate\Support\Facades\Mail::assertSentCount(1);

        $this->post(route('verification.send'), ['email' => 'asha@example.com'])->assertRedirect(route('verification.notice'))->assertSessionHas('status');
        \Illuminate\Support\Facades\Mail::assertSentCount(2);

        // Unknown or already-active addresses: same answer, no email.
        $this->post(route('verification.send'), ['email' => 'nobody@example.com'])->assertSessionHas('status');
        $active = $this->userWithRole(Access::CUSTOMER);
        $this->post(route('verification.send'), ['email' => $active->email])->assertSessionHas('status');
        \Illuminate\Support\Facades\Mail::assertSentCount(2);
    }

    public function test_resetting_the_password_also_activates_the_account(): void
    {
        $this->register('asha@example.com');
        $user = User::where('email', 'asha@example.com')->firstOrFail();
        $token = \Illuminate\Support\Facades\Password::createToken($user);

        $this->post(route('password.update'), ['token' => $token, 'email' => 'asha@example.com', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertRedirect(route('login'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_riders_registered_by_an_administrator_can_sign_in_straight_away(): void
    {
        $rider = \App\Filament\Resources\Riders\Pages\ManageRiders::saveRider(new \App\Models\Rider, [
            'name' => 'Juma Rider', 'email' => 'juma.rider@example.com', 'phone' => '0754 000 111',
            'password' => 'password123', 'vehicle' => 'motorcycle', 'is_active' => true,
        ]);

        $this->assertTrue($rider->fresh()->user->hasVerifiedEmail());
        $this->post(route('login'), ['email' => 'juma.rider@example.com', 'password' => 'password123'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_registration_works_on_a_server_whose_roles_were_never_seeded(): void
    {
        \Spatie\Permission\Models\Role::where('name', Access::CUSTOMER)->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->register('neema@example.com')->assertRedirect(route('verification.notice'));

        $this->assertTrue(User::where('email', 'neema@example.com')->firstOrFail()->hasRole(Access::CUSTOMER));
    }

    public function test_a_mail_outage_never_blocks_registration(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);

        $this->register('juma@example.com')->assertRedirect(route('verification.notice'))->assertSessionHas('warning');
        $this->assertDatabaseHas('users', ['email' => 'juma@example.com']);
    }

    public function test_a_notification_failure_never_blocks_activation(): void
    {
        $this->register('juma@example.com');
        $this->mock(\App\Services\Notifications\NotificationCenter::class)
            ->shouldReceive('record')->andThrow(new \RuntimeException('notifications down'));

        $this->get(User::where('email', 'juma@example.com')->firstOrFail()->activationUrl())->assertRedirect(route('login'));
        $this->assertTrue(User::where('email', 'juma@example.com')->firstOrFail()->hasVerifiedEmail());
    }

    public function test_admins_signing_in_on_the_shop_page_land_on_the_admin_dashboard(): void
    {
        $admin = $this->userWithRole(Access::SUPER_ADMIN, ['password' => 'secret123']);

        // They opened a customer page first, so the shop remembered it…
        $this->get(route('account.dashboard'))->assertRedirect(route('login'));
        // …but staff still go to the admin panel.
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'secret123'])->assertRedirect(url('/admin'));

        // An admin page they were trying to open is kept.
        auth()->logout();
        $this->get(url('/admin/orders'));
        session(['url.intended' => url('/admin/orders')]);
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'secret123'])->assertRedirect(url('/admin/orders'));

        // Customers still return to where they were going.
        auth()->logout();
        $customer = $this->userWithRole(Access::CUSTOMER, ['password' => 'secret123']);
        $this->get(route('account.orders.index'))->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $customer->email, 'password' => 'secret123'])->assertRedirect(route('account.orders.index'));
    }

    public function test_inactive_users_cannot_sign_in(): void
    {
        $user = $this->userWithRole(Access::CUSTOMER, ['password' => 'secret123', 'is_active' => false]);
        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_page_is_not_cached(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_addresses_are_private_to_their_owner(): void
    {
        $owner = $this->userWithRole(Access::CUSTOMER);
        $this->actingAs($owner)->post(route('account.addresses.store'), [
            'label' => 'Home', 'recipient_name' => 'Owner', 'phone' => '0712345678', 'district' => 'Kinondoni', 'ward' => 'Msasani',
        ])->assertRedirect(route('account.addresses'));

        $address = CustomerAddress::firstOrFail();
        $this->assertTrue($address->is_default);

        $other = $this->userWithRole(Access::CUSTOMER);
        $this->actingAs($other)->get(route('account.addresses.edit', $address))->assertNotFound();
        $this->actingAs($other)->delete(route('account.addresses.destroy', $address))->assertNotFound();
        $this->assertModelExists($address);
    }

    public function test_service_request_is_stored_and_honeypot_is_discarded(): void
    {
        $this->post(route('service-request.store'), [
            'service' => 'car_wash', 'name' => 'Juma', 'phone' => '0754 000 111', 'preferred_date' => now()->addDay()->toDateString(),
        ])->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseHas('service_requests', ['service' => 'car_wash', 'name' => 'Juma', 'status' => 'new']);

        $this->post(route('service-request.store'), ['service' => 'barber', 'name' => 'Bot', 'phone' => '0754000111', 'website' => 'spam']);
        $this->assertDatabaseMissing('service_requests', ['name' => 'Bot']);

        $this->post(route('service-request.store'), ['service' => 'x', 'name' => '', 'phone' => 'abc'])
            ->assertSessionHasErrors(['service', 'name', 'phone']);
    }

    public function test_customer_can_delete_their_account(): void
    {
        $user = $this->userWithRole(Access::CUSTOMER, ['password' => 'secret123']);
        $this->actingAs($user)->delete(route('account.destroy'), ['password_delete' => 'secret123'])->assertRedirect(route('shop.home'));
        $this->assertModelMissing($user);
    }
}
