<?php

namespace Tests\Feature;

use App\Filament\Pages\SearchEngine;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SearchTerm;
use App\Models\Unit;
use App\Models\User;
use App\Services\ProductSearch;
use App\Services\SearchAnalytics;
use App\Services\SearchSettings;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Search features added on top of the base search (tests run on the MySQL
 * fallback path with the Scout "collection" driver; the Meilisearch path is
 * exercised against a running engine — see README).
 */
class SearchEngineTest extends TestCase
{
    private function sell(Product $product, int $qty, string $paymentStatus = 'paid'): void
    {
        $user = User::factory()->create();
        $order = new Order(['user_id' => $user->id, 'customer_name' => 'T', 'customer_phone' => '0700000000', 'customer_email' => 't@example.test',
            'region' => 'Dar es Salaam', 'district' => 'Ilala', 'ward' => 'W', 'street' => 'S', 'landmark' => 'L',
            'subtotal' => $product->price * $qty, 'delivery_fee' => 0, 'total' => $product->price * $qty,
            'status' => 'delivered', 'payment_status' => $paymentStatus]);
        $order->order_number = 'LC-T'.uniqid();
        $order->save();
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name, 'sku' => $product->sku,
            'unit_label' => 'each', 'quantity' => $qty, 'unit_price' => $product->price, 'line_total' => $product->price * $qty]);
    }

    private function skus(string $q, array $filters = [], string $sort = 'relevance'): array
    {
        return app(ProductSearch::class)->search($q, $filters, $sort)->getCollection()->pluck('sku')->all();
    }

    public function test_index_document_has_discount_sales_and_unit_signals(): void
    {
        $p = Product::factory()->published()->withStock(5)->create(['price' => 8000, 'compare_at_price' => 10000, 'pack_size' => '5 kg']);
        $this->sell($p, 3);
        $this->sell($p, 7, 'pending');   // unpaid orders do not count

        $doc = $p->fresh()->toSearchableArray();

        $this->assertTrue($doc['on_sale']);
        $this->assertSame(20, $doc['discount_percent']);
        $this->assertSame(3, $doc['sales_count']);
        $this->assertSame(15, $doc['popularity']);
        $this->assertSame('5 kg', $doc['pack_size']);
        $this->assertSame($p->unit->code, $doc['unit']);
    }

    public function test_on_sale_filter_and_discount_sort(): void
    {
        Product::factory()->published()->create(['sku' => 'FULL', 'name' => 'Soap full price', 'price' => 1000]);
        Product::factory()->published()->create(['sku' => 'OFF10', 'name' => 'Soap small offer', 'price' => 900, 'compare_at_price' => 1000]);
        Product::factory()->published()->create(['sku' => 'OFF50', 'name' => 'Soap big offer', 'price' => 500, 'compare_at_price' => 1000]);

        $this->assertSame(['OFF50', 'OFF10'], $this->skus('soap', ['on_sale' => true], 'discount'));
        $this->assertSame('OFF50', $this->skus('soap', [], 'discount')[0]);
    }

    public function test_best_selling_sort_uses_paid_sales(): void
    {
        $a = Product::factory()->published()->create(['sku' => 'A', 'name' => 'Rice A']);
        $b = Product::factory()->published()->create(['sku' => 'B', 'name' => 'Rice B']);
        $c = Product::factory()->published()->create(['sku' => 'C', 'name' => 'Rice C']);
        $this->sell($b, 9);
        $this->sell($c, 4);
        $this->sell($a, 50, 'pending');

        $this->assertSame(['B', 'C', 'A'], $this->skus('rice', [], 'best_selling'));
    }

    public function test_brand_and_unit_facets_and_filters(): void
    {
        $kg = Unit::factory()->create(['code' => 'kgx', 'name' => 'Kilo X']);
        Product::factory()->published()->create(['sku' => 'S1', 'name' => 'Sugar one', 'brand' => 'Kilombero', 'unit_id' => $kg->id]);
        Product::factory()->published()->create(['sku' => 'S2', 'name' => 'Sugar two', 'brand' => 'Kilombero']);
        Product::factory()->published()->create(['sku' => 'S3', 'name' => 'Sugar three', 'brand' => 'Mtibwa']);

        $search = app(ProductSearch::class);
        $search->search('sugar');
        $this->assertSame(['Kilombero' => 2, 'Mtibwa' => 1], $search->facets['brand']);
        $this->assertSame(1, $search->facets['unit']['kgx']);
        $this->assertNotNull($search->priceStats['min']);

        $this->assertEqualsCanonicalizing(['S1', 'S2'], $this->skus('sugar', ['brand' => 'Kilombero']));
        $this->assertSame(['S1'], $this->skus('sugar', ['unit' => 'kgx']));
    }

    public function test_stop_words_are_ignored_in_fallback_search(): void
    {
        Product::factory()->published()->create(['sku' => 'MILK', 'name' => 'Fresh Milk']);

        $this->assertSame(['MILK'], $this->skus('the milk'));
    }

    public function test_search_click_and_cart_add_are_attributed_to_the_term(): void
    {
        $p = Product::factory()->published()->withStock(10)->create(['name' => 'Basmati Rice']);

        $this->get(route('shop.catalogue', ['q' => 'Rice']))->assertOk()->assertSee('sq=Rice', false);
        $this->get(route('shop.product', ['slug' => $p->slug, 'sq' => 'Rice']))->assertOk()->assertSee('name="sq"', false);
        $this->get(route('shop.product', ['slug' => $p->slug, 'sq' => 'rice']))->assertOk();   // same session: counted once
        $this->post(route('cart.add'), ['product_id' => $p->id, 'quantity' => 1, 'sq' => 'rice'])->assertRedirect();

        $term = SearchTerm::where('term', 'rice')->firstOrFail();
        $this->assertSame(1, $term->searches);
        $this->assertSame(1, $term->clicks);
        $this->assertSame(1, $term->cart_adds);
        $this->assertSame(1, (int) DB::table('search_daily_stats')->where('term', 'rice')->where('product_id', $p->id)->value('cart_adds'));

        $summary = SearchAnalytics::summary(7);
        $this->assertSame(100.0, $summary['ctr']);
        $this->assertSame(100.0, $summary['cart_rate']);
    }

    public function test_autocomplete_offers_popular_searches_when_empty(): void
    {
        SearchAnalytics::recordSearch('maziwa', 3);
        SearchAnalytics::recordSearch('maziwa', 3);
        SearchAnalytics::recordSearch('nothing here', 0);   // zero-result terms are not suggested

        $this->getJson(route('shop.suggest', ['q' => '']))->assertOk()->assertJsonPath('popular', ['maziwa']);
    }

    public function test_highlighted_names_are_escaped(): void
    {
        $p = Product::factory()->published()->create(['name' => 'Rice <script>x</script>']);

        $this->get(route('shop.catalogue', ['q' => 'rice']))->assertOk()->assertDontSee('<script>x</script>', false);
    }

    public function test_out_of_stock_product_shows_in_stock_alternatives(): void
    {
        $sold = Product::factory()->published()->create(['name' => 'Cola 500 ml']);
        $alt = Product::factory()->published()->withStock(4)->create(['name' => 'Cola 1 L', 'category_id' => $sold->category_id]);

        $this->get(route('shop.product', $sold->slug))->assertOk()
            ->assertSee('In-stock alternatives')->assertSee($alt->name);
    }

    public function test_settings_payload_reflects_admin_choices(): void
    {
        SearchSettings::save(['stop_words' => ['The', ' YA '], 'boost_popular' => false, 'boost_on_sale' => true, 'typo_one' => 5, 'typo_two' => 9]);

        $s = SearchSettings::indexSettings(embedderExists: true);

        $this->assertSame(['the', 'ya'], $s['stopWords']);
        $this->assertContains('discount_percent:desc', $s['rankingRules']);
        $this->assertNotContains('popularity:desc', $s['rankingRules']);
        $this->assertSame(['oneTypo' => 5, 'twoTypos' => 9], $s['typoTolerance']['minWordSizeForTypos']);
        $this->assertSame([SearchSettings::EMBEDDER => null], $s['embedders']);   // semantic off → embedder removed
        $this->assertSame('sku', $s['distinctAttribute']);
    }

    public function test_search_engine_page_requires_search_permission(): void
    {
        $this->actingAs($this->userWithRole(Access::SUPER_ADMIN))
            ->get(SearchEngine::getUrl())->assertOk()->assertSee('Search engine');
        $this->actingAs($this->userWithRole(Access::PRODUCT_MANAGER))
            ->get(SearchEngine::getUrl())->assertOk();
        $this->actingAs($this->userWithRole(Access::CUSTOMER_CARE))
            ->get(SearchEngine::getUrl())->assertForbidden();
    }
}
