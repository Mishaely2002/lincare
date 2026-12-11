<?php

/*
 * Services that are announced on the site but not running yet. Each one gets
 * its own "Under Development" page at /services/{key}. When a service goes
 * live, remove its entry here and point its links (home page cards and the
 * header Services menu) at the real feature.
 */
return [
    'car-wash' => [
        'title' => 'Car Wash Booking',
        'icon' => 'car',
        'blurb' => 'Soon you will be able to book a LinCare car wash online — choose a time, pick your package and drive away sparkling.',
    ],
    'barber' => [
        'title' => 'Barber Shop Booking',
        'icon' => 'scissors',
        'blurb' => 'Soon you will be able to find a professional LinCare barber and book your appointment in just a few taps.',
    ],
    'real-estate' => [
        'title' => 'LinCare Real Estate',
        'icon' => 'home',
        'blurb' => 'Soon you will be able to browse homes, plots and investment properties with LinCare Real Estate.',
    ],
];
