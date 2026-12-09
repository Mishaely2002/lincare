<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Support\Access;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    public function test_product_manager_can_create_a_product_with_images(): void
    {
        Storage::fake('public');
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $category = Category::factory()->create();
        $unit = Unit::factory()->create();

        Livewire::actingAs($manager)->test(CreateProduct::class)
            ->fillForm([
                'name' => 'Basmati Rice 5 kg',
                'name_sw' => 'Mchele wa Basmati',
                'sku' => 'rice-bas-5',
                'category_id' => $category->id,
                'unit_id' => $unit->id,
                'price' => 21000,
                'status' => 'published',
                'tags' => ['mchele'],
                'images' => [['path' => [UploadedFile::fake()->image('rice.jpg', 600, 600)], 'alt' => 'Rice bag']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('sku', 'RICE-BAS-5')->firstOrFail();
        $this->assertSame(21000, $product->price);
        $this->assertSame('published', $product->status);
        $this->assertNotNull($product->published_at);
        $this->assertSame($manager->id, $product->created_by);
        $this->assertCount(1, $product->images);
        Storage::disk('public')->assertExists($product->images->first()->path);
        $this->assertNotNull($product->inventory, 'An inventory row is created with every product');
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.created', 'auditable_id' => $product->id]);
    }

    public function test_sku_must_be_unique_and_price_positive(): void
    {
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $existing = Product::factory()->create(['sku' => 'DUP-1']);

        Livewire::actingAs($manager)->test(CreateProduct::class)
            ->fillForm([
                'name' => 'Another', 'sku' => 'DUP-1', 'category_id' => $existing->category_id,
                'unit_id' => $existing->unit_id, 'price' => 0,
            ])
            ->call('create')
            ->assertHasFormErrors(['sku' => 'unique', 'price']);
    }

    public function test_price_change_is_audited_with_before_and_after(): void
    {
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create(['price' => 5000]);

        Livewire::actingAs($manager)->test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['price' => 5500])
            ->call('save')
            ->assertHasNoFormErrors();

        $log = AuditLog::where('action', 'product.price_changed')->where('auditable_id', $product->id)->firstOrFail();
        $this->assertSame(['price' => 5000], $log->old_values);
        $this->assertSame(['price' => 5500], $log->new_values);
        $this->assertSame($manager->id, $log->user_id);
    }

    public function test_publish_unpublish_archive_and_soft_delete(): void
    {
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();

        $page = Livewire::actingAs($manager)->test(ListProducts::class);
        $page->callAction(TestAction::make('publish')->table($product));
        $this->assertSame('published', $product->fresh()->status);

        $page->callAction(TestAction::make('unpublish')->table($product));
        $this->assertSame('draft', $product->fresh()->status);

        $page->callAction(TestAction::make('archive')->table($product));
        $this->assertSame('archived', $product->fresh()->status);

        $page->callAction(TestAction::make('delete')->table($product));
        $this->assertSoftDeleted($product);
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.status_changed', 'auditable_id' => $product->id]);
    }

    public function test_photos_can_be_managed_from_the_product_list(): void
    {
        Storage::fake('public');
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();
        Storage::disk('public')->put('products/old.jpg', 'x');
        $product->images()->create(['path' => 'products/old.jpg', 'sort_order' => 0]);

        Livewire::actingAs($manager)->test(ListProducts::class)
            ->mountAction(TestAction::make('photos')->table($product))
            ->assertSchemaStateSet(['photos' => ['products/old.jpg']])
            ->setActionData(['photos' => [
                UploadedFile::fake()->image('front.jpg', 400, 400),
                UploadedFile::fake()->image('side.png', 400, 400),
            ]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $product->refresh()->load('images');
        $this->assertCount(2, $product->images, 'Replaced: old photo removed, two new ones added');
        Storage::disk('public')->assertMissing('products/old.jpg');
        Storage::disk('public')->assertExists($product->images[0]->path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.photos_updated', 'auditable_id' => $product->id]);

        // Inventory managers cannot change photos.
        Livewire::actingAs($this->userWithRole(Access::INVENTORY_MANAGER))->test(ListProducts::class)
            ->assertActionHidden(TestAction::make('photos')->table($product));
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $manager = $this->userWithRole(Access::PRODUCT_MANAGER);
        $product = Product::factory()->create();

        Livewire::actingAs($manager)->test(ListCategories::class)
            ->callAction(TestAction::make('delete')->table($product->category));

        $this->assertNotSoftDeleted($product->category);
    }

    public function test_subcategories_and_category_visibility(): void
    {
        $parent = Category::factory()->create(['name' => 'Beverages']);
        $child = Category::factory()->create(['name' => 'Soft Drinks', 'parent_id' => $parent->id]);
        $product = Product::factory()->published()->withStock(5)->create(['category_id' => $child->id]);

        $this->get(route('shop.category', $parent->slug))->assertOk()->assertSee($product->name);

        $parent->update(['is_active' => false]);
        $this->get(route('shop.product', $product->slug))->assertNotFound();
        $this->get(route('shop.category', $child->slug))->assertNotFound();
    }
}
