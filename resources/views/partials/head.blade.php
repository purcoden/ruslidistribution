{{-- Meta shared by every page: app identity, PWA and assets. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="{{ config('group.theme_color') }}">
<meta name="application-name" content="{{ config('group.short_name') }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="{{ config('group.short_name') }}">
<link rel="apple-touch-icon" href="{{ \App\Support\BrandAsset::url('images/pwa/icon-180.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ \App\Support\BrandAsset::url('images/pwa/icon-192.png') }}">
<title>{{ $title }} · {{ config('group.short_name') }}</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])
