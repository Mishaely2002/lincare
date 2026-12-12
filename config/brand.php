<?php

return [
    'logo' => 'images/images.png',

    'colors' => [
        'primary' => '#0500FE',
        'red' => '#E80909',
        'deep' => '#08085A',
        'white' => '#FFFFFF',
        'light' => '#F7F7F7',
    ],

    'company' => 'Lin Care Home Company Limited',
    'shop_name' => 'LinCare Supermarket',

    'phone' => env('BRAND_PHONE', '0717998873'),
    'whatsapp' => env('BRAND_WHATSAPP'),
    'email' => env('BRAND_EMAIL'),
    'address' => env('BRAND_ADDRESS', 'Dar es Salaam, Tanzania'),

    'social' => [
        'facebook' => env('BRAND_FACEBOOK_URL'),
        'x' => env('BRAND_X_URL'),
        'instagram' => env('BRAND_INSTAGRAM_URL'),
        'youtube' => env('BRAND_YOUTUBE_URL'),
    ],

    'branches' => [
        [
            'name' => 'Tegeta',
            'address' => 'Wazo Road, near The Lux',
            'phone' => '0675093029',
        ],
        [
            'name' => 'Mbezi ya Chini',
            'address' => 'At Zena\'s place, near Abson Bridge',
            'phone_label' => 'Mbezi Beach',
            'phone' => '0717998873',
        ],
    ],
];
