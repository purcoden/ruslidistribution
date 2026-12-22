<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#FBF6F0">
    <title>{{ $company->name }} — Furniture for every room</title>
    <meta name="description" content="Shop sofas, chairs, tables, beds and storage from {{ $company->name }}. Delivery or pick-up from our store.">
    <meta property="og:title" content="{{ $company->name }} — Furniture for every room">
    <meta property="og:type" content="website">
    <link rel="icon" href="{{ \App\Support\BrandAsset::url('images/brand/ana-furniture.png') }}">
    @viteReactRefresh
    @vite('resources/furniture/main.jsx')
</head>
<body class="antialiased">
    <div id="root"
         data-api="{{ url(trim(config('store.furniture.path'), '/').'/api') }}"
         data-logo="{{ \App\Support\BrandAsset::url($company->logo_path ?: 'images/brand/ana-furniture.png') }}"
         data-group="{{ route('home') }}"></div>
    <noscript>Please turn on JavaScript to use the {{ $company->name }} shop.</noscript>
</body>
</html>
