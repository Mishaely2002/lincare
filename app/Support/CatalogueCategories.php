<?php

namespace App\Support;

/** LinCare Supermarket's official category list (code => name, Swahili name, examples). */
final class CatalogueCategories
{
    public const LIST = [
        'BEV' => ['Beverages', 'Vinywaji', 'Coca-Cola, Fanta, Sprite, Red Bull, Kilimanjaro water, juices'],
        'DAI' => ['Dairy & Milk', 'Maziwa', 'Tanga Fresh, Asas, Lato Milk, Nido, soya milk'],
        'BRK' => ['Breakfast & Spreads', 'Kifungua Kinywa', "Kellogg's Corn Flakes, Tobi peanut butter"],
        'TEA' => ['Tea & Coffee', 'Chai na Kahawa', 'Africafe, Nescafe, Chai Bora'],
        'BAK' => ['Bakery', 'Mikate na Keki', 'Supa Loaf, Jubilee bread, cakes'],
        'SNK' => ['Snacks & Confectionery', 'Vitafunio na Pipi', "Digestive, Snickers, Lay's, Pringles, cashew nuts"],
        'PAN' => ['Cooking & Pantry', 'Mahitaji ya Jikoni', 'Sundrop and Korie cooking oil, Peptang sauce, Santa Lucia pasta'],
        'MEA' => ['Meat & Deli', 'Nyama na Soseji', "Saint Michael's sausages"],
        'BAB' => ['Baby Care', 'Mahitaji ya Watoto', 'Huggies diapers'],
        'PER' => ['Personal Care', 'Usafi Binafsi', 'Softcare and Lavy pads, Citron soap, toothpaste, tissue'],
        'HOU' => ['Household & Cleaning', 'Usafi wa Nyumbani', 'MAQ detergent, Sta-Soft, White Wash, Micky shoe polish'],
        'HOM' => ['Home & Kitchenware', 'Vyombo vya Nyumbani', 'Mugs, food containers'],
        'TOY' => ['Toys & Kids', 'Michezo ya Watoto', 'Water guns, footballs'],
        'ELE' => ['Electronics & Accessories', 'Vifaa vya Kielektroniki', 'Headphones, game controllers'],
    ];

    /** Old (pre-December 2026) category names → new code, used once to move products. */
    public const LEGACY_MAP = [
        'Beverages' => 'BEV', 'Soft Drinks' => 'BEV', 'Water' => 'BEV', 'Juice' => 'BEV',
        'Tea & Coffee' => 'TEA',
        'Dairy Products' => 'DAI', 'Milk' => 'DAI', 'Yoghurt' => 'DAI',
        'Snacks & Treats' => 'SNK',
        'Personal Care' => 'PER',
        'Household Cleaning' => 'HOU',
        'Cooking Essentials' => 'PAN', 'Cooking Oil' => 'PAN', 'Sugar' => 'PAN', 'Salt' => 'PAN', 'Spices' => 'PAN',
        'Grains & Cereals' => 'PAN', 'Rice' => 'PAN', 'Maize Flour' => 'PAN', 'Whole Maize Flour' => 'PAN',
        'Wheat Flour' => 'PAN', 'Beans & Pulses' => 'PAN',
        // Fresh produce has no own category in the official list: filed under Cooking & Pantry.
        'Vegetables' => 'PAN', 'Fruits' => 'PAN', 'Frozen Foods' => 'MEA',
    ];
}
