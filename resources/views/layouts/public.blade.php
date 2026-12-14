<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a3b1e">
    <link rel="icon" type="image/png" sizes="192x192" href="/images/pwa/icon-192.png">
    <title>@yield('title') · Karier {{ $company->name }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-canvas">
<header class="border-b border-line bg-white">
    <div class="mx-auto flex max-w-3xl items-center gap-3 px-5 py-4">
        <a href="{{ route('careers.index', $company->code) }}" class="flex items-center gap-3">
            <img src="{{ asset($company->logo_path) }}" alt="" class="size-11 rounded-lg border border-line bg-white object-contain p-1">
            <div class="leading-tight"><div class="font-bold">{{ $company->name }}</div><div class="text-xs text-muted">Karier</div></div>
        </a>
    </div>
</header>
<main class="mx-auto max-w-3xl px-5 py-8">@yield('content')</main>
<footer class="mx-auto max-w-3xl px-5 pb-10 text-center text-xs text-muted">&copy; {{ now()->year }} {{ $company->name }}. Data lamaran Anda hanya dipakai untuk keperluan seleksi.</footer>
</body>
</html>
