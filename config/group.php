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

    // Contact details on the public site. A blank value hides that line.
    'contact' => [
        'address' => env('GROUP_ADDRESS', '82 Palmerston Road, Hornsby NSW 2077, Australia'),
        'phone' => env('GROUP_PHONE', '+61 420 907 873'),
        'email' => env('GROUP_EMAIL', 'edy@ruslidistributions.com.au'),
    ],

    // Landing page copy per company code. The company in STORE_COMPANY links to the web store instead of showing its channel.
    // tint/accent colour the card behind each logo. url: the business's own online shop, once it has one.
    'businesses' => [
        'SHOP' => ['summary' => 'Rice, noodles, snacks, drinks, toiletries and household supplies, in our shop and our online shop.', 'channel' => 'In store and online', 'tint' => '#eaf2fe', 'accent' => '#1659c7', 'url' => env('ANA_SHOP_URL')],
        'FOOD' => ['summary' => 'Food distributor supplying shops and wholesalers, with trade pricing by the carton.', 'channel' => 'Trade shop online', 'tint' => '#eef5e6', 'accent' => '#3d7b1b'],
        'FURN' => ['summary' => 'Furniture in our store and our online shop.', 'channel' => 'In store and online', 'tint' => '#fdf1e6', 'accent' => '#c2410c', 'url' => env('ANA_FURNITURE_URL')],
    ],
];
