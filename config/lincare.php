<?php

return [

    /*
    | Product photos are stored on the server's own disk (the "public" disk:
    | storage/app/public/products), never in the database or a paid cloud service.
    | PRODUCT_IMAGE_MAX_KB limits each photo (admin uploads and CSV/ZIP imports);
    | the server's PHP upload_max_filesize must be at least this large.
    */
    'product_images' => [
        'max_kb' => max(100, (int) env('PRODUCT_IMAGE_MAX_KB', 4096)),
        'max_per_product' => 8,
    ],

];
