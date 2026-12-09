<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\ProductImportService;
use App\Support\CatalogueCategories;
use Tests\TestCase;

class CategoryStructureTest extends TestCase
{
    public function test_apply_categories_replaces_tree_with_the_official_fourteen(): void
    {
        // An old-style tree with products.
        $grains = Category::factory()->create(['name' => 'Grains & Cereals']);
        $rice = Category::factory()->create(['name' => 'Rice', 'parent_id' => $grains->id]);
        $bev = Category::factory()->create(['name' => 'Beverages']);
        $tea = Category::factory()->create(['name' => 'Tea & Coffee', 'parent_id' => $bev->id]);
        $fruit = Category::factory()->create(['name' => 'Fruits']);
        $p1 = Product::factory()->create(['category_id' => $rice->id]);
        $p2 = Product::factory()->create(['category_id' => $tea->id]);
        $p3 = Product::factory()->create(['category_id' => $fruit->id]);

        $this->artisan('lincare:apply-categories')->assertSuccessful();
        $this->artisan('lincare:apply-categories')->assertSuccessful(); // idempotent

        $active = Category::orderBy('sort_order')->get();
        $this->assertSame(array_keys(CatalogueCategories::LIST), $active->pluck('code')->all(), 'Exactly the 14 official categories, in order');
        $this->assertTrue($active->every(fn ($c) => $c->parent_id === null && $c->is_active));

        $this->assertSame('PAN', $p1->fresh()->category->code);
        $this->assertSame('TEA', $p2->fresh()->category->code);
        $this->assertSame('PAN', $p3->fresh()->category->code);
        $this->assertSame($bev->id, Category::where('code', 'BEV')->value('id'), 'Matching categories are renamed, not recreated');
        $this->assertSoftDeleted($rice);
    }

    public function test_import_accepts_category_codes(): void
    {
        Category::factory()->create(['name' => 'Beverages', 'code' => 'bev']);
        Unit::factory()->create(['code' => 'bottle']);
        $this->assertSame('BEV', Category::first()->code, 'Codes are stored upper-case');

        $result = app(ProductImportService::class)->validateRow(
            ['sku' => 'COLA-1', 'name' => 'Cola', 'category' => 'bev', 'unit' => 'bottle', 'price' => '1000'], 'upsert', null);

        $this->assertSame([], $result['errors']);
        $this->assertSame(Category::first()->id, $result['attributes']['category_id']);
    }

    public function test_footer_shows_both_branches(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Tegeta')->assertSee('Wazo Road, near The Lux')->assertSee('0675 093 029')
            ->assertSee('Mbezi ya Chini')->assertSee('near Abson Bridge')->assertSee('tel:+255717998873', false);
    }
}
