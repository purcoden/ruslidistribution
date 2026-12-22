<?php

return [
    // Company code whose customers can order through the web store.
    'company' => env('STORE_COMPANY', 'FOOD'),

    // Address of the shop: example.com/ana-food. The old /store addresses redirect here.
    'path' => env('STORE_PATH', 'ana-food'),

    // ANA Furniture's retail online shop: example.com/ana-furniture. Prices are public and shoppers sign up without approval.
    'furniture' => [
        'company' => env('FURNITURE_COMPANY', 'FURN'),
        'path' => env('FURNITURE_PATH', 'ana-furniture'),
    ],

    // Location code the shop's cashier screen sells from.
    'pos_location' => env('STORE_POS_LOCATION', 'WH'),
];
