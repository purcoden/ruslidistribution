<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    @include('partials.head', ['title' => trim($__env->yieldContent('title', 'Order'))])
</head>
<body class="min-h-screen bg-canvas">
<header class="border-b border-line bg-white">
    <div class="mx-auto flex max-w-5xl items-center gap-3 px-4 py-3">
        <span class="text-base font-bold">{{ $storeCompany->name }}</span><span class="text-sm text-muted">Trade orders</span>
        @auth('customer')
            <form method="POST" action="{{ route('store.logout') }}" class="ml-auto" data-no-confirm>@csrf
                <button class="min-h-11 rounded-lg px-3 text-sm font-medium text-muted hover:bg-canvas hover:text-ink">Sign out</button></form>
        @endauth
    </div>
    @auth('customer')
        <nav class="mx-auto flex max-w-5xl gap-1 overflow-x-auto px-3" aria-label="Store">
            @foreach ([['store.home', 'Order'], ['store.orders', 'My orders'], ['store.invoices', 'Invoices']] as [$route, $label])
                <a href="{{ route($route) }}" @class(['flex min-h-11 items-center whitespace-nowrap border-b-2 px-3 text-sm font-medium', 'border-brand-600 text-ink' => request()->routeIs($route.'*'), 'border-transparent text-muted hover:text-ink' => ! request()->routeIs($route.'*')])>{{ $label }}</a>
            @endforeach
        </nav>
    @endauth
</header>
<main class="mx-auto max-w-5xl px-4 py-5">
    <x-flash />
    @yield('content')
</main>
<x-ios-alert />
</body>
</html>
