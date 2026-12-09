<?php

namespace Tests\Feature;

use App\Filament\Widgets\DashboardKpis;
use App\Filament\Widgets\OrdersStats;
use App\Filament\Widgets\ProductsShowcase;
use App\Filament\Widgets\QuickActions;
use App\Filament\Widgets\RecentOrders;
use App\Filament\Widgets\SalesAnalyticsChart;
use App\Filament\Widgets\TopCategoriesChart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\Access;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardAndHomeTest extends TestCase
{
    private function paidOrder(Product $product): Order
    {
        $order = Order::create(['customer_name' => 'Asha Juma', 'customer_phone' => '0712345678', 'subtotal' => 24000, 'total' => 24000]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2, 'unit_price' => 12000, 'line_total' => 24000]);
        $order->forceFill(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'awaiting_customer_care_confirmation'])->save();

        return $order;
    }

    public function test_dashboard_widgets_render_with_real_data(): void
    {
        $product = Product::factory()->published()->withStock(3)->create(['name' => 'Sundrop Oil 1L', 'price' => 12000]);
        $order = $this->paidOrder($product);
        $this->actingAs($this->userWithRole(Access::SUPER_ADMIN));

        $this->get('/admin')->assertOk()->assertSee('Admin Dashboard')->assertSee('admin-theme.css')->assertSee('Shopping Made Easy!');

        Livewire::test(DashboardKpis::class)->assertOk()->assertSee('Total Sales')->assertSee('TSh 24,000')->assertSee('Low Stock Items');
        Livewire::test(SalesAnalyticsChart::class)->assertOk()->assertSee('Sales Analytics');
        Livewire::test(TopCategoriesChart::class)->assertOk()->assertSee('Top Categories');
        Livewire::test(RecentOrders::class)->assertOk()->assertSee($order->order_number)->assertSee('Asha Juma');
        Livewire::test(QuickActions::class)->assertOk()->assertSee('Add Product')->assertSee('Manage Orders');
        Livewire::test(ProductsShowcase::class)->assertOk()->assertSee('Sundrop Oil 1L');
        Livewire::test(OrdersStats::class)->assertOk()->assertSee('Needs confirmation');
        Livewire::test(SalesAnalyticsChart::class, ['pageFilters' => ['period' => 'this_year']])->assertOk();
    }

    public function test_customer_care_sees_only_permitted_shortcuts(): void
    {
        $this->actingAs($this->userWithRole(Access::CUSTOMER_CARE));

        $this->get('/admin')->assertOk();
        Livewire::test(QuickActions::class)->assertSee('Manage Orders')->assertDontSee('Add Product')->assertDontSee('Store Settings');
    }

    public function test_supermarket_home_shows_hero_categories_offers_and_cart_summary(): void
    {
        $offer = Product::factory()->published()->withStock(10)->create(['name' => 'Coca-Cola 1.5L', 'price' => 2400, 'compare_at_price' => 3000]);

        $this->post(route('cart.add'), ['product_id' => $offer->id, 'quantity' => 2]);

        $this->get(route('shop.home'))->assertOk()
            ->assertSee('Fresh Products')->assertSee('Better Life!')
            ->assertSee('hero-canned-basket-1920.webp')
            ->assertSee('Shop by Categories')
            ->assertSee('Special Offers')->assertSee('Coca-Cola 1.5L')->assertSee('-20%')
            ->assertSee('Up to')                         // real max discount badge
            ->assertSee('Your Cart Summary')->assertSee('TSh 4,800')
            ->assertSee('Proceed to Checkout')
            ->assertSee('Track Order');
    }

    public function test_footer_shows_stores_and_only_configured_social_links(): void
    {
        config(['brand.whatsapp' => null, 'brand.social' => ['facebook' => null, 'x' => null, 'instagram' => null, 'youtube' => null]]);

        $this->get(route('home'))->assertOk()
            ->assertSee('Our Stores')->assertSee('Wazo Road, near The Lux')->assertSee('Shop Smart. Live Better.')
            ->assertSee('Send us a message')->assertDontSee('Follow Us:')->assertDontSee('aria-label="Facebook"', false);

        config(['brand.social.facebook' => 'https://facebook.com/example-lincare']);

        $this->get(route('home'))->assertOk()->assertSee('Follow Us:')
            ->assertSee('https://facebook.com/example-lincare')->assertDontSee('aria-label="YouTube"', false);
    }

    public function test_discount_badge_hidden_when_no_offers(): void
    {
        Product::factory()->published()->withStock(10)->create(['price' => 2400]);

        $this->get(route('shop.home'))->assertOk()->assertDontSee('Up to')->assertSee('Popular Picks')->assertSee('Your cart is empty');
    }
}
