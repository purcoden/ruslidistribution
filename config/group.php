<?php

/*
|--------------------------------------------------------------------------
| Parent company
|--------------------------------------------------------------------------
|
| Identity of the group that owns every company in the companies table. Used
| by the sign-in page, app shell, dashboard, PWA and copyright line.
|
*/

return [
    'name' => 'Rusli Distributions Pty Ltd',
    'short_name' => 'Rusli Distributions',
    'tagline' => 'Imports / Exports',
    'logo' => 'images/brand/rusli-mark.png',
    'theme_color' => '#0b2559',

    // Landing page copy per company code. The company in STORE_COMPANY links to the web store instead of showing its channel.
    'businesses' => [
        'SHOP' => ['summary' => 'Groceries and everyday essentials, in store and online.', 'channel' => 'Online shop coming soon'],
        'FOOD' => ['summary' => 'Food distribution for shops and wholesalers.', 'channel' => 'Trade shop online'],
        'FURN' => ['summary' => 'Furniture in our showroom and online, ready to ship or made to order.', 'channel' => 'Online shop coming soon'],
    ],
];
