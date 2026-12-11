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

    public function test_registration_creates_a_customer(): void
    {
        $this->post(route('register'), [
            'name' => 'Asha Mohamed', 'email' => 'asha@example.com', 'phone' => '0712 345 678',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('shop.home'));

        $user = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole(Access::CUSTOMER));
        $this->assertFalse($user->canAccessPanel(\Filament\Facades\Filament::getPanel('admin')));
    }

    public function test_registration_works_on_a_server_whose_roles_were_never_seeded(): void
    {
        \Spatie\Permission\Models\Role::where('name', Access::CUSTOMER)->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->post(route('register'), [
            'name' => 'Neema Ali', 'email' => 'neema@example.com', 'phone' => '0713 345 678',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('shop.home'));

        $this->assertTrue(User::where('email', 'neema@example.com')->firstOrFail()->hasRole(Access::CUSTOMER));
    }

    public function test_a_notification_failure_never_blocks_registration(): void
    {
        $this->mock(\App\Services\Notifications\NotificationCenter::class)
            ->shouldReceive('record')->andThrow(new \RuntimeException('notifications down'));

        $this->post(route('register'), [
            'name' => 'Juma Said', 'email' => 'juma@example.com', 'phone' => '0714 345 678',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('shop.home'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'juma@example.com']);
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
