<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a3b1e">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#0a3b1e">
    <meta name="application-name" content="ERP BINAGROUP">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="ERP Bina">
    <link rel="apple-touch-icon" href="/images/pwa/icon-180.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/images/pwa/icon-192.png">
    <title>@yield('title') · ERP BINAGROUP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh">
<header class="sticky top-0 z-20 flex h-14 items-center gap-3 bg-brand-900 px-4 text-white">
    <a href="@yield('back')" class="-ml-2 flex size-11 items-center justify-center rounded-lg hover:bg-white/10" aria-label="Kembali">
        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>
    </a>
    <div class="min-w-0 flex-1 leading-tight">
        <div class="truncate text-sm font-semibold">@yield('title')</div>
        <div class="truncate text-xs text-brand-100/70">{{ $activeCompany->name }}</div>
    </div>
</header>
<main class="mx-auto flex max-w-lg flex-col gap-4 px-4 pb-[calc(2rem+env(safe-area-inset-bottom))] pt-4">
    <x-flash />
    <x-offline-banner />
    @yield('content')
</main>
<x-action-dialog />
</body>
</html>
