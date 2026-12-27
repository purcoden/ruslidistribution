@props(['group', 'active'])
@php
    $groups = [
        'access' => [['Users', 'users.index', 'users.view'], ['Roles & permissions', 'roles.index', 'users.view']],
        'products' => [['Products', 'products.index', 'products.view'], ['Categories', 'categories.index', 'products.view'], ['Brands', 'brands.index', 'products.view']],
        'settings' => [['Company & GST', 'settings.company', 'companies.view'], ['Tax codes', 'settings.tax-codes.index', 'companies.view'], ['Locations', 'settings.locations.index', 'companies.view'], ['Price levels', 'settings.price-levels.index', 'pricing.view'], ['Payment terms', 'settings.payment-terms.index', 'pricing.view'], ['Card & online payments', 'settings.gateways.index', 'pricing.view'], ['Web store', 'settings.store', 'pricing.view'], ['Promotions', 'settings.promotions', 'pricing.view'], ['Emails', 'settings.emails', 'pricing.view'], ['Web content', 'settings.content', 'products.view']],
        'sales' => [['Orders', 'sales.orders.index', 'orders.view'], ['Deliveries', 'sales.deliveries.index', 'deliveries.view'], ['Invoices', 'sales.invoices.index', 'invoices.view'], ['Refunds', 'sales.refunds.index', 'invoices.view'], ['Payments', 'sales.payments.index', 'invoices.view'], ['Receivables', 'sales.receivables.index', 'invoices.view']],
        'stock' => [['Stock', 'stock.index', 'stock.view'], ['Min & max', 'stock.limits', 'stock.view'], ['Transfers', 'stock.transfers.index', 'stock.view'], ['Adjustments', 'stock.adjustments.index', 'stock.view'], ['Counts', 'stock.counts.index', 'stock.view'], ['Expiry', 'stock.expiry', 'stock.view']],
        'labels' => [['Print', 'labels.print', 'labels.view'], ['To reprint', 'labels.reprints', 'labels.view'], ['Templates', 'labels.templates.index', 'labels.update']],
        'purchasing' => [['Orders', 'purchasing.orders.index', 'purchasing.view'], ['Receiving', 'purchasing.receipts.index', 'purchasing.view'], ['Returns', 'purchasing.returns.index', 'purchasing.view'], ['Suggestions', 'purchasing.suggestions.index', 'purchasing.view']],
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
