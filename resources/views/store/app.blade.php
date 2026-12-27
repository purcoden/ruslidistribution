<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#FAF8F3">
    <title>{{ $company->name }} — Good Food for Every Kitchen</title>
    <meta name="description" content="Official {{ $company->name }} online shop: food for homes, shops and kitchens, by the pack or carton. Sign in for trade pricing.">
    <meta property="og:title" content="{{ $company->name }} — Good Food for Every Kitchen">
    <meta property="og:type" content="website">
    @include('partials.favicon', ['icon' => 'ana-food'])
    @viteReactRefresh
    @vite('resources/storefront/main.tsx')
</head>
<body class="bg-[#FAF8F3] text-[#14291A] antialiased">
    <div id="root"
         data-api="{{ url(config('store.path').'/api') }}"
         data-staff-login="{{ route('store.staff') }}"
         data-panel="{{ route('dashboard') }}"></div>
    <noscript>Please turn on JavaScript to use the {{ $company->name }} shop.</noscript>
</body>
</html>
