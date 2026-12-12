<?php

namespace Tests\Feature;

use App\Models\DeliveryArea;
use App\Models\Product;
use App\Support\Access;
use Tests\TestCase;

/** "Share my location" on the customer's saved addresses, and reuse of that pin at checkout. */
class AddressLocationTest extends TestCase
{
    private function address(array $overrides = []): array
    {
        return $overrides + [
            'label' => 'Home', 'recipient_name' => 'Sara Makala', 'phone' => '0712 345 678',
            'district' => 'Kinondoni', 'ward' => 'Wazo', 'street' => 'Mtaa wa Amani 12',
        ];
    }

    public function test_new_address_form_asks_for_the_device_location(): void
    {
        $customer = $this->userWithRole(Access::CUSTOMER);

        $this->actingAs($customer)->get(route('account.addresses.create'))->assertOk()
            ->assertSee('Share my location')
            ->assertSee('data-auto ', false)                      // browser permission prompt on open
            ->assertSee('data-prefix=""', false)
            ->assertSee('name="latitude"', false)
            ->assertSee('name="longitude"', false)
            ->assertSee('js/lincare-map.js', false)
            ->assertSee('vendor/leaflet/leaflet.js', false);
    }

    public function test_shared_location_is_saved_with_the_address_and_shown_when_editing(): void
    {
        $customer = $this->userWithRole(Access::CUSTOMER);

        $this->actingAs($customer)->post(route('account.addresses.store'), $this->address([
            'latitude' => '-6.6612345', 'longitude' => '39.2145678',
        ]))->assertRedirect(route('account.addresses'));

        $address = $customer->addresses()->sole();
        $this->assertEqualsWithDelta(-6.6612345, $address->latitude, 0.0000001);
        $this->assertEqualsWithDelta(39.2145678, $address->longitude, 0.0000001);

        $this->get(route('account.addresses.edit', $address))->assertOk()
            ->assertSee('Update my location')
            ->assertSee('Remove location')
            ->assertSee('data-existing', false)
            ->assertDontSee('data-auto ', false);                 // no repeat prompt once a pin is saved
    }

    public function test_address_without_location_is_still_accepted_and_half_a_pin_is_rejected(): void
    {
        $customer = $this->userWithRole(Access::CUSTOMER);

        $this->actingAs($customer)->post(route('account.addresses.store'), $this->address())
            ->assertRedirect(route('account.addresses'));
        $this->assertNull($customer->addresses()->sole()->latitude);

        $this->post(route('account.addresses.store'), $this->address(['label' => 'Work', 'latitude' => '-6.7']))
            ->assertSessionHasErrors('longitude');
    }

    public function test_removing_the_location_clears_it(): void
    {
        $customer = $this->userWithRole(Access::CUSTOMER);
        $address = $customer->addresses()->create($this->address(['latitude' => -6.66, 'longitude' => 39.21]));

        $this->actingAs($customer)->put(route('account.addresses.update', $address), $this->address(['latitude' => '', 'longitude' => '']))
            ->assertRedirect(route('account.addresses'));
        $this->assertNull($address->fresh()->latitude);
    }

    public function test_checkout_offers_the_saved_address_pin(): void
    {
        DeliveryArea::create(['region' => 'Dar es Salaam', 'district' => 'Kinondoni', 'ward' => 'Wazo']);
        $customer = $this->userWithRole(Access::CUSTOMER);
        $customer->addresses()->create($this->address(['latitude' => -6.6612345, 'longitude' => 39.2145678, 'is_default' => true]));
        $product = Product::factory()->published()->withStock(5)->create();

        $this->actingAs($customer)->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->get(route('checkout'))->assertOk()
            ->assertSee('Pin from your saved address')
            ->assertSee('name="gps_latitude" value="-6.6612345"', false)
            ->assertSee('name="gps_longitude" value="39.2145678"', false);
    }

    public function test_checkout_without_a_saved_pin_is_unchanged(): void
    {
        DeliveryArea::create(['region' => 'Dar es Salaam', 'district' => 'Kinondoni', 'ward' => 'Wazo']);
        $customer = $this->userWithRole(Access::CUSTOMER);
        $customer->addresses()->create($this->address());
        $product = Product::factory()->published()->withStock(5)->create();

        $this->actingAs($customer)->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->get(route('checkout'))->assertOk()
            ->assertDontSee('Pin from your saved address')
            ->assertSee('name="gps_latitude" value=""', false);
    }
}
