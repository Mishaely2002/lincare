<?php

/*
 * LinCare brand identity. The logo is the client-supplied file, kept with
 * its original filename and format. Never recolour or redraw it.
 */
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

    // Customer-support contacts. Only configured values are shown on the site.
    'phone' => env('BRAND_PHONE', '0717998873'),
    // WhatsApp number (any format, e.g. 0717998873). Leave empty to hide WhatsApp buttons.
    'whatsapp' => env('BRAND_WHATSAPP'),
    'email' => env('BRAND_EMAIL'),
    'address' => env('BRAND_ADDRESS', 'Dar es Salaam, Tanzania'),

    // Social profile URLs for the footer. Empty values are hidden (never guessed).
    // WhatsApp uses the support WhatsApp number above / Store settings.
    'social' => [
        'facebook' => env('BRAND_FACEBOOK_URL'),
        'x' => env('BRAND_X_URL'),
        'instagram' => env('BRAND_INSTAGRAM_URL'),
        'youtube' => env('BRAND_YOUTUBE_URL'),
    ],

    // Store branches (footer, product page, pickup points, emails).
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
