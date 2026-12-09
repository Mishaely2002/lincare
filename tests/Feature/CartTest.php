<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Support\Access;
use Tests\TestCase;

class CartTest extends TestCase
{
    public function test_guest_can_add_update_and_remove_items(): void
    {
        $product = Product::factory()->published()->withStock(10)->create(['price' => 2500]);

        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2])->assertSessionHas('status');
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);

        $item = CartItem::firstOrFail();
        $this->assertSame(3, $item->quantity);
        $this->assertSame(2500, $item->unit_price);

        $this->get(route('cart.show'))->assertOk()->assertSee('TSh 7,500');

        $this->patch(route('cart.update', $item), ['quantity' => 5]);
        $this->assertSame(5, $item->fresh()->quantity);

        $this->delete(route('cart.remove', $item));
        $this->assertModelMissing($item);
    }

    public function test_quantity_cannot_exceed_stock_or_purchase_limit(): void
    {
        $product = Product::factory()->published()->withStock(3)->create();
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 4])->assertSessionHas('error');
        $this->assertSame(0, CartItem::count());

        $limited = Product::factory()->published()->withStock(50)->create(['max_per_order' => 2]);
        $this->post(route('cart.add'), ['product_id' => $limited->id, 'quantity' => 3])->assertSessionHas('error');

        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 0])->assertSessionHasErrors('quantity');
    }

    public function test_unpublished_or_out_of_stock_products_cannot_be_added(): void
    {
        $draft = Product::factory()->withStock(5)->create();
        $empty = Product::factory()->published()->create();

        $this->post(route('cart.add'), ['product_id' => $draft->id])->assertSessionHas('error');
        $this->post(route('cart.add'), ['product_id' => $empty->id])->assertSessionHas('error');
        $this->assertSame(0, CartItem::count());
    }

    public function test_browser_supplied_price_is_ignored(): void
    {
        $product = Product::factory()->published()->withStock(5)->create(['price' => 9000]);
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1, 'price' => 1]);

        $this->assertSame(9000, CartItem::firstOrFail()->unit_price);
    }

    public function test_guest_cart_merges_on_login_and_persists_for_user(): void
    {
        $product = Product::factory()->published()->withStock(10)->create();
        $user = $this->userWithRole(Access::CUSTOMER, ['password' => 'secret123']);

        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]);
        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret123'])->assertRedirect();

        $cart = Cart::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(2, $cart->items()->value('quantity'));
        $this->assertSame(1, Cart::count(), 'Guest cart is removed after merging');
    }

    public function test_customer_cannot_modify_another_customers_cart(): void
    {
        $product = Product::factory()->published()->withStock(10)->create();
        $owner = $this->userWithRole(Access::CUSTOMER);
        $item = Cart::create(['user_id' => $owner->id])->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => $product->price]);

        $this->actingAs($this->userWithRole(Access::CUSTOMER))
            ->patch(route('cart.update', $item), ['quantity' => 5])->assertForbidden();
        $this->delete(route('cart.remove', $item))->assertForbidden();
        $this->assertSame(1, $item->fresh()->quantity);
    }

    public function test_json_add_returns_count(): void
    {
        $product = Product::factory()->published()->withStock(10)->create();
        $this->postJson(route('cart.add'), ['product_id' => $product->id, 'quantity' => 3])
            ->assertOk()->assertJson(['ok' => true, 'count' => 3]);
    }
}
