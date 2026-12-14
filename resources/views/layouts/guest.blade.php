<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta name="robots" content="noindex">
    @include('partials.head', ['title' => trim($__env->yieldContent('title'))])
</head>
<body class="min-h-screen bg-white">
<div class="flex min-h-screen flex-col lg:flex-row">
    <x-auth-brand />

    <main class="flex flex-1 flex-col lg:w-2/5 lg:shrink-0 lg:items-center lg:justify-center lg:px-8 lg:py-10">
        <x-auth-brand-mobile />

        <div class="my-auto w-full max-w-sm self-center px-5 py-10 sm:px-0">
            @if (session('status'))<div role="status" class="mb-4 rounded-lg border border-brand-100 bg-brand-50 px-4 py-3 text-sm font-medium text-brand-700">{{ session('status') }}</div>@endif
            @yield('content')
            <p class="mt-8 text-center text-sm"><a href="{{ route('login') }}" class="font-medium text-brand-700 hover:underline">Kembali ke halaman masuk</a></p>
            <x-copyright class="mt-10" />
        </div>
    </main>
</div>
</body>
</html>
