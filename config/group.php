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
    // tint/accent colour the card behind each logo.
    'businesses' => [
        'SHOP' => ['summary' => 'Groceries and everyday essentials for households, in store and online.', 'channel' => 'Online shop coming soon', 'tint' => '#eaf2fe', 'accent' => '#1659c7'],
        'FOOD' => ['summary' => 'Food distribution for shops, cafés, restaurants and wholesalers, with trade pricing by the carton.', 'channel' => 'Trade shop online', 'tint' => '#eef5e6', 'accent' => '#3d7b1b'],
        'FURN' => ['summary' => 'Furniture in our showroom and online, ready to ship or made to order.', 'channel' => 'Online shop coming soon', 'tint' => '#fdf1e6', 'accent' => '#c2410c'],
    ],
];
