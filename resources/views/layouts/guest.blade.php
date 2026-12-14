<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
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
<body class="min-h-screen bg-white">
<div class="flex min-h-screen flex-col lg:flex-row">
    <x-auth-brand />

    <main class="flex flex-1 flex-col lg:w-2/5 lg:shrink-0 lg:items-center lg:justify-center lg:px-8 lg:py-10">
        <x-auth-brand-mobile :lead="'Masuk kembali ke ERP BINAGROUP.'" />

        <div class="my-auto w-full max-w-sm self-center px-5 py-10 sm:px-0">
            @if (session('status'))<div role="status" class="mb-4 rounded-lg border border-brand-100 bg-brand-50 px-4 py-3 text-sm font-medium text-brand-700">{{ session('status') }}</div>@endif
            @yield('content')
            <p class="mt-8 text-center text-sm"><a href="{{ route('login') }}" class="font-medium text-brand-700 hover:underline">Kembali ke halaman masuk</a></p>
            <p class="mt-10 text-center text-xs text-muted">&copy; {{ now()->year }} Bina Group. Seluruh hak cipta.</p>
        </div>
    </main>
</div>
</body>
</html>
