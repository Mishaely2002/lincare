<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;

/**
 * DEMONSTRATION DATA ONLY (PROJECT.md §8.3). Not the LinCare catalogue.
 * Every SKU starts with "DEMO-" so demo items are easy to find and remove:
 *   Product::where('sku', 'like', 'DEMO-%')->get()->each->delete();
 * Run explicitly:  php artisan db:seed --class=DemoCatalogueSeeder
 */
class DemoCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $cat = fn (string $code) => Category::where('code', $code)->value('id');
        $unit = fn (string $code) => Unit::where('code', $code)->value('id');

        $items = [
            ['DEMO-RICE-5', 'Long Grain Rice 5 kg', 'Mchele 5 kg', 'PAN', 'packet', '5 kg', 17500, null, ['mchele wa kilo 5']],
            ['DEMO-RICE-1', 'Long Grain Rice 1 kg', 'Mchele 1 kg', 'PAN', 'kg', '1 kg', 3800, null, []],
            ['DEMO-SEMBE-2', 'Maize Flour 2 kg', 'Unga wa Sembe 2 kg', 'PAN', 'packet', '2 kg', 4200, 4500, []],
            ['DEMO-DONA-2', 'Whole Maize Flour 2 kg', 'Unga wa Dona 2 kg', 'PAN', 'packet', '2 kg', 3900, null, []],
            ['DEMO-OIL-3', 'Sunflower Cooking Oil 3 L', 'Mafuta ya Kupikia 3 L', 'PAN', 'bottle', '3 L', 16500, null, []],
            ['DEMO-OIL-1', 'Sunflower Cooking Oil 1 L', 'Mafuta ya Kupikia 1 L', 'PAN', 'bottle', '1 L', 6200, null, []],
            ['DEMO-SUGAR-1', 'White Sugar 1 kg', 'Sukari 1 kg', 'PAN', 'kg', '1 kg', 3500, null, []],
            ['DEMO-SALT-1', 'Iodised Salt 1 kg', 'Chumvi 1 kg', 'PAN', 'packet', '1 kg', 1200, null, []],
            ['DEMO-COLA-500', 'Coca-Cola 500 ml', 'Coca-Cola 500 ml', 'BEV', 'bottle', '500 ml', 1000, null, []],
            ['DEMO-WATER-15', 'Drinking Water 1.5 L', 'Maji ya Kunywa 1.5 L', 'BEV', 'bottle', '1.5 L', 1000, null, []],
            ['DEMO-MILK-500', 'Fresh Milk 500 ml', 'Maziwa Fresh 500 ml', 'DAI', 'packet', '500 ml', 1500, null, []],
            ['DEMO-TOMATO-1', 'Tomatoes 1 kg', 'Nyanya 1 kg', 'PAN', 'kg', '1 kg', 2500, null, ['nyanya']],
            ['DEMO-BANANA', 'Sweet Bananas (bunch)', 'Ndizi Mbivu', 'PAN', 'bunch', null, 3000, null, ['ndizi']],
            ['DEMO-SOAP-800', 'Laundry Bar Soap 800 g', 'Sabuni ya Kufulia 800 g', 'HOU', 'piece', '800 g', 2800, null, []],
            ['DEMO-TEA-100', 'Black Tea Leaves 100 g', 'Majani ya Chai 100 g', 'TEA', 'packet', '100 g', 2000, null, []],
        ];

        $inventory = app(InventoryService::class);

        foreach ($items as $i => [$sku, $name, $sw, $category, $u, $pack, $price, $compare, $tags]) {
            if (! ($categoryId = $cat($category)) || ! ($unitId = $unit($u)) || Product::withTrashed()->where('sku', $sku)->exists()) {
                continue;
            }

            $product = Product::create([
                'sku' => $sku, 'name' => $name, 'name_sw' => $sw, 'category_id' => $categoryId, 'unit_id' => $unitId,
                'pack_size' => $pack, 'price' => $price, 'compare_at_price' => $compare,
                'short_description' => 'Demonstration product. Replace with real catalogue data.',
                'status' => 'published', 'is_featured' => $i < 8, 'tags' => $tags, 'brand' => 'Demo',
            ]);

            $stock = [40, 25, 60, 30, 18, 3, 50, 70, 120, 90, 0, 15, 12, 35, 4][$i] ?? 10;
            if ($stock > 0) {
                $inventory->record($product, 'received', $stock, 'Demo opening stock');
            }
        }
    }
}
