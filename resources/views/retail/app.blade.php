<!DOCTYPE html>
<html lang="en-AU" data-shop="{{ $shop }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $page['theme'] }}">
    <title>{{ $company->name }} — {{ $page['tagline'] }}</title>
    <meta name="description" content="{{ str_replace(':name', $company->name, $page['description']) }}">
    <meta property="og:title" content="{{ $company->name }} — {{ $page['tagline'] }}">
    <meta property="og:type" content="website">
    <link rel="icon" href="{{ \App\Support\BrandAsset::url($page['logo']) }}">
    @viteReactRefresh
    @vite('resources/retail/main.jsx')
</head>
<body class="antialiased">
    <div id="root"
         data-shop="{{ $shop }}"
         data-api="{{ $api }}"
         data-logo="{{ \App\Support\BrandAsset::url($company->logo_path ?: $page['logo']) }}"
         data-group="{{ route('home') }}"></div>
    <noscript>Please turn on JavaScript to use the {{ $company->name }} shop.</noscript>
</body>
</html>
