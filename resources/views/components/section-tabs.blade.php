@props(['group', 'active'])
@php
    $groups = [
        'access' => [['Users', 'users.index', 'users.view'], ['Roles & permissions', 'roles.index', 'users.view']],
        'products' => [['Products', 'products.index', 'products.view'], ['Categories', 'categories.index', 'products.view'], ['Brands', 'brands.index', 'products.view']],
        'settings' => [['Company & GST', 'settings.company', 'companies.view'], ['Tax codes', 'settings.tax-codes.index', 'companies.view']],
    ];
    $items = collect($groups[$group] ?? [])->filter(fn ($i) => auth()->user()->can($i[2]));
@endphp
@if ($items->count() > 1)
    <nav class="flex flex-wrap gap-2" aria-label="Sections">
        @foreach ($items as [$label, $route])
            <a href="{{ route($route) }}" @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $active === $route, 'border-line bg-white' => $active !== $route]) @if ($active === $route) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
@endif
