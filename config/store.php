<?php

return [
    // Company code whose customers can order through the web store.
    'company' => env('STORE_COMPANY', 'FOOD'),

    // Address of the shop: example.com/ana-food. The old /store addresses redirect here.
    'path' => env('STORE_PATH', 'ana-food'),

    // Location code the shop's cashier screen sells from.
    'pos_location' => env('STORE_POS_LOCATION', 'WH'),
];
