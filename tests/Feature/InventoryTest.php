<?php

namespace Tests\Feature;

use App\Filament\Resources\Inventories\Pages\ManageInventories;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\InventoryService;
use App\Support\Access;
use Filament\Actions\Testing\TestAction;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    private InventoryService $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inventory = app(InventoryService::class);
    }

    public function test_receipts_and_adjustments_update_stock_and_ledger(): void
    {
        $user = $this->userWithRole(Access::INVENTORY_MANAGER);
        $this->actingAs($user);
        $product = Product::factory()->create();

        $this->inventory->record($product, 'received', 20, null, $user, 'DN-001');
        $this->inventory->record($product, 'damaged', 3, 'Torn packets', $user);
        $this->inventory->record($product, 'adjustment', -2, 'Stock take difference', $user);

        $this->assertSame(15, $product->inventory()->value('quantity_on_hand'));
        $this->assertSame([20, -3, -2], InventoryMovement::where('product_id', $product->id)->orderBy('id')->pluck('quantity')->all());
        $this->assertSame([20, 17, 15], InventoryMovement::where('product_id', $product->id)->orderBy('id')->pluck('balance_after')->all());
        $this->assertSame($user->id, InventoryMovement::latest('id')->value('user_id'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'inventory.damaged', 'auditable_id' => $product->id]);
    }

    public function test_stock_can_never_go_negative(): void
    {
        $product = Product::factory()->withStock(2)->create();

        $this->expectException(InvalidArgumentException::class);
        $this->inventory->record($product, 'damaged', 5, 'Broken');
    }

    public function test_manual_adjustments_require_a_reason(): void
    {
        $product = Product::factory()->withStock(2)->create();

        $this->expectException(InvalidArgumentException::class);
        $this->inventory->record($product, 'adjustment', -1, '');
    }

    public function test_ledger_is_append_only(): void
    {
        $product = Product::factory()->withStock(2)->create();
        $movement = InventoryMovement::firstOrFail();

        $this->expectException(\LogicException::class);
        $movement->update(['quantity' => 999]);
    }

    public function test_stock_take_records_the_difference(): void
    {
        $product = Product::factory()->withStock(10)->create();
        $m = $this->inventory->setCount($product, 7, 'Monthly count');

        $this->assertSame(-3, $m->quantity);
        $this->assertSame(7, $product->inventory()->value('quantity_on_hand'));
        $this->assertNull($this->inventory->setCount($product, 7, 'Recount'));
    }

    public function test_many_sequential_changes_stay_consistent(): void
    {
        $product = Product::factory()->withStock(100)->create();
        for ($i = 0; $i < 25; $i++) {
            $this->inventory->record($product, 'sold', 2, null);
        }
        $this->assertSame(50, $product->inventory()->value('quantity_on_hand'));
        $this->assertSame(50, (int) InventoryMovement::where('product_id', $product->id)->sum('quantity'));
    }

    public function test_inventory_manager_records_movement_through_admin(): void
    {
        $user = $this->userWithRole(Access::INVENTORY_MANAGER);
        $product = Product::factory()->create();

        Livewire::actingAs($user)->test(ManageInventories::class)
            ->removeTableFilters()
            ->callAction(TestAction::make('record')->table($product->inventory), ['type' => 'received', 'quantity' => 12, 'reason' => 'Supplier delivery'])
            ->assertHasNoFormErrors();

        $this->assertSame(12, $product->inventory()->value('quantity_on_hand'));
    }

    public function test_product_manager_cannot_record_stock(): void
    {
        $user = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();

        Livewire::actingAs($user)->test(ManageInventories::class)
            ->removeTableFilters()
            ->assertActionHidden(TestAction::make('record')->table($product->inventory));
    }
}
