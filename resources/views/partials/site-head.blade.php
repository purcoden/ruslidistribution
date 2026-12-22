{{-- Head for public pages: no PWA manifest and no app script, so the backoffice app is never offered here. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="{{ config('group.theme_color') }}">
<meta name="description" content="{{ $description }}">
<link rel="apple-touch-icon" href="{{ \App\Support\BrandAsset::url('images/pwa/icon-180.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ \App\Support\BrandAsset::url('images/pwa/icon-192.png') }}">
<title>{{ $title }}</title>
@vite('resources/css/app.css')
