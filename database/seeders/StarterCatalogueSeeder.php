<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\SearchSynonym;
use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * Editable starting structure (PROJECT.md §6.3). These are suggestions for
 * administrators to adjust, not a permanent hard-coded catalogue. Existing
 * records are never overwritten.
 */
class StarterCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['kg', 'Kilogram', 'Kilo'], ['g', 'Gram', 'Gramu'], ['l', 'Litre', 'Lita'], ['ml', 'Millilitre', 'Mililita'],
            ['packet', 'Packet', 'Pakiti'], ['bottle', 'Bottle', 'Chupa'], ['piece', 'Piece', 'Kipande'],
            ['tin', 'Tin', 'Kopo'], ['bunch', 'Bunch', 'Fungu'], ['tray', 'Tray', 'Trei'], ['carton', 'Carton', 'Katoni'],
        ];
        foreach ($units as [$code, $name, $sw]) {
            Unit::firstOrCreate(['code' => $code], ['name' => $name, 'name_sw' => $sw]);
        }

        // The official LinCare category list (App\Support\CatalogueCategories).
        $i = 0;
        foreach (\App\Support\CatalogueCategories::LIST as $code => [$name, $sw, $examples]) {
            Category::withTrashed()->firstOrCreate(['code' => $code], [
                'name' => $name, 'name_sw' => $sw, 'description' => 'For example: '.$examples.'.',
                'parent_id' => null, 'sort_order' => (++$i) * 10, 'is_active' => true,
            ]);
        }

        $synonyms = [
            'mchele' => ['rice'],
            'unga wa sembe' => ['maize flour', 'sembe', 'maize meal'],
            'dona' => ['whole maize flour'],
            'unga wa ngano' => ['wheat flour', 'ngano'],
            'mafuta ya kupikia' => ['cooking oil', 'mafuta'],
            'sukari' => ['sugar'],
            'chumvi' => ['salt'],
            'maziwa' => ['milk'],
            'mtindi' => ['yoghurt', 'yogurt'],
            'maji' => ['water'],
            'soda' => ['soft drink', 'fizzy drink'],
            'cocacola' => ['coca-cola', 'coca cola', 'coke'],
            'maharage' => ['beans'],
            'matunda' => ['fruits', 'fruit'],
            'mboga' => ['vegetables', 'veggies'],
            'sabuni' => ['soap', 'detergent'],
            'chai' => ['tea'],
            'kahawa' => ['coffee'],
            'mayai' => ['eggs'],
            'mkate' => ['bread'],
            // Units, so "mchele kilo 5" finds "Rice 5 kg".
            'kilo' => ['kg', 'kilogram', 'kilogramu'],
            'lita' => ['litre', 'liter', 'litres'],
            'gramu' => ['gram', 'grams'],
            'mililita' => ['ml', 'millilitre'],
            'pakiti' => ['packet', 'pack'],
            'chupa' => ['bottle'],
            'katoni' => ['carton', 'box'],
            'vitunguu' => ['onions', 'onion'],
            'nyanya' => ['tomatoes', 'tomato'],
            'ndizi' => ['banana', 'bananas'],
            'embe' => ['mango', 'mangoes'],
            'viazi' => ['potatoes', 'potato'],
            'mafuta' => ['oil'],
            'juisi' => ['juice'],
            // Category / brand words seen in store.
            'nepi' => ['diapers', 'pampers'],
            'mkate' => ['bread', 'loaf'],
            'soseji' => ['sausages', 'sausage'],
            'karanga' => ['peanuts', 'nuts', 'cashew nuts'],
            'vikombe' => ['mugs', 'cups'],
            'tishu' => ['tissue', 'toilet paper'],
        ];
        foreach ($synonyms as $term => $words) {
            SearchSynonym::withoutEvents(fn () => SearchSynonym::firstOrCreate(['term' => $term], ['synonyms' => $words, 'is_active' => true]));
        }
    }
}
