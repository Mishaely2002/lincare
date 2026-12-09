<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SearchSynonym;
use App\Services\ProductSearch;
use Tests\TestCase;

/**
 * Tests run with the Scout "collection" driver, so these exercise the MySQL
 * fallback search and the index-eligibility rules. Typo tolerance itself is
 * provided by Meilisearch and verified against the running engine (see README).
 */
class SearchTest extends TestCase
{
    private function search(string $q, array $filters = [], string $sort = 'relevance')
    {
        return app(ProductSearch::class)->search($q, $filters, $sort)->getCollection()->pluck('sku')->all();
    }

    public function test_only_customer_visible_products_are_indexable(): void
    {
        $published = Product::factory()->published()->create();
        $draft = Product::factory()->create();
        $archived = Product::factory()->create(['status' => 'archived']);
        $hiddenCat = Product::factory()->published()->create(['category_id' => Category::factory()->create(['is_active' => false])]);

        $this->assertTrue($published->shouldBeSearchable());
        $this->assertFalse($draft->shouldBeSearchable());
        $this->assertFalse($archived->shouldBeSearchable());
        $this->assertFalse($hiddenCat->shouldBeSearchable());
    }

    public function test_index_document_reflects_mysql_price_and_stock(): void
    {
        $p = Product::factory()->published()->withStock(3)->create(['price' => 4200, 'tags' => ['sembe']]);
        $doc = $p->fresh()->toSearchableArray();

        $this->assertSame(4200, $doc['price']);
        $this->assertTrue($doc['in_stock']);
        $this->assertSame(['sembe'], $doc['tags']);
        $this->assertContains($p->category_id, $doc['category_ids']);
    }

    public function test_synonyms_partial_names_and_compact_spelling(): void
    {
        SearchSynonym::create(['term' => 'mchele', 'synonyms' => ['rice']]);
        SearchSynonym::create(['term' => 'mafuta ya kupikia', 'synonyms' => ['cooking oil']]);
        SearchSynonym::create(['term' => 'sukari', 'synonyms' => ['sugar']]);

        Product::factory()->published()->create(['sku' => 'RICE', 'name' => 'Long Grain Rice 5 kg']);
        Product::factory()->published()->create(['sku' => 'OIL', 'name' => 'Sunflower Cooking Oil 3 L']);
        Product::factory()->published()->create(['sku' => 'SUGAR', 'name' => 'White Sugar', 'name_sw' => 'Sukari']);
        Product::factory()->published()->create(['sku' => 'COLA', 'name' => 'Coca-Cola 500 ml']);
        Product::factory()->create(['sku' => 'DRAFT', 'name' => 'Rice draft']);

        $this->assertSame(['RICE'], $this->search('mchele'));
        $this->assertSame(['RICE'], $this->search('rice'));
        $this->assertSame(['OIL'], $this->search('mafuta ya kupikia'));
        $this->assertSame(['SUGAR'], $this->search('sukari'));
        $this->assertSame(['SUGAR'], $this->search('sugar'));
        $this->assertSame(['COLA'], $this->search('cocacola'));
        $this->assertSame(['RICE'], $this->search('long gra'));
        $this->assertSame(['OIL'], $this->search('oil'));
        $this->assertSame([], $this->search('zzzz'));
    }

    public function test_filters_and_sorting(): void
    {
        $cat = Category::factory()->create();
        Product::factory()->published()->withStock(5)->create(['sku' => 'A', 'name' => 'Juice A', 'price' => 3000, 'category_id' => $cat->id]);
        Product::factory()->published()->create(['sku' => 'B', 'name' => 'Juice B', 'price' => 1000, 'category_id' => $cat->id]);
        Product::factory()->published()->withStock(5)->create(['sku' => 'C', 'name' => 'Juice C', 'price' => 2000]);

        $this->assertSame(['B', 'C', 'A'], $this->search('juice', [], 'price_asc'));
        $this->assertSame(['A', 'B'], $this->search('juice', ['category' => $cat], 'price_desc'));
        $this->assertSame(['C', 'A'], $this->search('juice', ['in_stock' => true], 'price_asc'));
        $this->assertSame(['C'], $this->search('juice', ['min_price' => 1500, 'max_price' => 2500]));
    }

    public function test_synonym_changes_queue_a_settings_sync(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        SearchSynonym::create(['term' => 'Maji ', 'synonyms' => [' Water', 'water']]);

        \Illuminate\Support\Facades\Bus::assertDispatched(\App\Jobs\SyncSearchSettings::class);
        $this->assertDatabaseHas('search_synonyms', ['term' => 'maji']);
        $this->assertSame(['water'], SearchSynonym::first()->synonyms);
        $this->assertSame(['maji'], SearchSynonym::map()['water']);
    }

    public function test_suggest_endpoint_and_rebuild_command(): void
    {
        Product::factory()->published()->create(['name' => 'Fresh Milk 500 ml']);

        Category::factory()->create(['name' => 'Milk & Dairy']);

        $this->getJson(route('shop.suggest', ['q' => 'milk']))->assertOk()
            ->assertJsonPath('results.0.name', 'Fresh Milk 500 ml')
            ->assertJsonPath('categories.0.name', 'Milk & Dairy')
            ->assertJsonPath('total', 1);

        $this->artisan('lincare:search-rebuild')->assertSuccessful();
    }
}
