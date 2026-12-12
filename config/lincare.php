<?php

return [

    'product_images' => [
        'max_kb' => max(100, (int) env('PRODUCT_IMAGE_MAX_KB', 4096)),
        'max_per_product' => 8,
    ],

];
