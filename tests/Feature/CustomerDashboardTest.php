<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\WishlistItem;
use App\Support\Access;
use Tests\TestCase;

class CustomerDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::put(['free_delivery_threshold' => 70000, 'default_delivery_fee' => 3000, 'payment_window_minutes' => 60]);
    }

    public function test_cart_page_has_checkout_button_and_free_delivery_progress(): void
    {
        $product = Product::factory()->published()->withStock(10)->create(['price' => 20000]);
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]);   // 40,000

        $this->get(route('cart.show'))->assertOk()
            ->assertSee('Sign in to checkout')->assertSee(route('cart.continue'))
            ->assertSee('TSh 30,000')->assertSee('more for FREE delivery in Dar es Salaam')
            ->assertSee('Continue shopping');
    }

    public function test_guest_continuing_from_cart_signs_in_and_lands_on_dashboard_with_cart(): void
    {
        $product = Product::factory()->published()->withStock(10)->create(['name' => 'Azam Maize Flour 5kg', 'price' => 35000]);
        $user = $this->userWithRole(Access::CUSTOMER, ['password' => 'secret123']);

        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]);   // 70,000
        $this->get(route('cart.continue'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertSee('Your cart is saved.');

        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret123'])->assertRedirect(route('cart.continue'));
        $this->get(route('cart.continue'))->assertRedirect(route('account.dashboard').'#your-cart');

        $this->get(route('account.dashboard'))->assertOk()
            ->assertSee('Azam Maize Flour 5kg')
            ->assertSee('You qualify for FREE delivery in Dar es Salaam!')
            ->assertSee('FREE in Dar es Salaam')
            ->assertSee('Confirm order &amp; request delivery', false)
            ->assertSee(route('checkout'));
    }

    public function test_new_customer_registering_from_cart_lands_on_dashboard(): void
    {
        $product = Product::factory()->published()->withStock(10)->create(['price' => 5000]);
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->get(route('cart.continue'));

        $this->post(route('register'), [
            'name' => 'Neema Mushi', 'email' => 'neema@example.test', 'phone' => '0712000222',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertRedirect(route('cart.continue'));

        $this->get(route('account.dashboard'))->assertOk()->assertSee('Habari, Neema!')
            ->assertSee($product->name)->assertSee('TSh 65,000');   // more needed for free delivery
    }

    public function test_dashboard_shows_payment_needed_tracker_buy_again_and_wishlist_alerts(): void
    {
        $user = $this->userWithRole(Access::CUSTOMER);
        $rice = Product::factory()->published()->withStock(20)->create(['name' => 'Pishori Rice 5kg', 'price' => 18000]);
        $oil = Product::factory()->published()->withStock(20)->create(['name' => 'Sundrop Oil 3L', 'price' => 21000, 'compare_at_price' => 25000]);

        $unpaid = Order::create(['user_id' => $user->id, 'customer_name' => 'A', 'customer_phone' => '0712345678', 'subtotal' => 18000, 'delivery_fee' => 3000, 'total' => 21000, 'payment_expires_at' => now()->addMinutes(40)]);
        OrderItem::create(['order_id' => $unpaid->id, 'product_id' => $rice->id, 'product_name' => $rice->name, 'quantity' => 1, 'unit_price' => 18000, 'line_total' => 18000]);

        $paid = Order::create(['user_id' => $user->id, 'customer_name' => 'A', 'customer_phone' => '0712345678', 'subtotal' => 72000, 'total' => 72000]);
        OrderItem::create(['order_id' => $paid->id, 'product_id' => $rice->id, 'product_name' => $rice->name, 'quantity' => 4, 'unit_price' => 18000, 'line_total' => 72000]);
        $paid->forceFill(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'out_for_delivery'])->save();

        WishlistItem::create(['user_id' => $user->id, 'product_id' => $oil->id]);

        $this->actingAs($user)->get(route('account.dashboard'))->assertOk()
            ->assertSee('Complete payment for order #'.$unpaid->order_number)
            ->assertSee(route('account.orders.pay', $unpaid))->assertSee('data-countdown', false)
            ->assertSee('Track your order')->assertSee('A rider is on the way')
            ->assertSee('Buy again')->assertSee('Pishori Rice 5kg')
            ->assertSee('Wishlist alerts')->assertSee('Price drop −16%', false)
            ->assertSee('TSh 72,000')      // total spent counts verified payments only
            ->assertSee('Your cart is empty');
    }

    public function test_dashboard_requires_sign_in(): void
    {
        $this->get(route('account.dashboard'))->assertRedirect(route('login'));
        $this->get(route('cart.continue'))->assertRedirect(route('login'));
    }
}
