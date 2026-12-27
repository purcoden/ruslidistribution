<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @if ($refresh)<meta http-equiv="refresh" content="4;url={{ $refresh }}">@endif
    <title>Payment · {{ $company->name }}</title>
    @vite('resources/css/app.css')
</head>
@php
    use App\Support\Money;
    $counter = $payment && $payment->kind !== 'web';
    [$title, $text] = match ($state) {
        'paid' => ['Payment received', $counter ? 'Thank you. The cashier can see it too, so you can put your phone away.' : ($order?->isOpen() ? "Thank you. We’ll get order {$order->number} ready." : 'Thank you.')],
        'pending' => $refresh
            ? ['Checking your payment', 'This takes a few seconds. The page updates by itself.']
            : ['We haven’t received your payment', $order ? "Order {$order->number} is saved. You can pay it now or later." : 'Ask the cashier to try again.'],
        'nothing' => ['Nothing to pay', $order->status === 'cancelled' || $order->status === 'rejected' ? "Order {$order->number} was cancelled." : "Order {$order->number} is already paid. Thank you."],
        'failed' => ['The payment page didn’t open', "You haven’t been charged. Order {$order->number} is saved: try again in a moment, or contact us to pay another way."],
        default => ['Payment cancelled', $order ? "You haven’t been charged. Order {$order->number} is saved." : 'You haven’t been charged. Ask the cashier to try again.'],
    };
    $good = in_array($state, ['paid', 'nothing'], true);
@endphp
<body class="bg-canvas text-ink" @if ($colour) style="--color-brand-600: {{ $colour }}; --color-brand-700: color-mix(in srgb, {{ $colour }} 85%, black)" @endif>
<main class="mx-auto max-w-md px-5 pb-[max(2rem,env(safe-area-inset-bottom))] pt-8 sm:pt-16">
    @if ($logo)<img src="{{ \App\Support\BrandAsset::url($logo) }}" alt="{{ $company->name }}" class="h-16 w-auto object-contain">@else<p class="text-lg font-bold">{{ $company->name }}</p>@endif

    <div class="py-10" role="status">
        @if ($refresh)
            <svg class="size-12 animate-spin text-brand-600 motion-reduce:animate-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.2-8.6"/></svg>
        @elseif ($good)
            <svg class="size-12 text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.7 2.7L16 9.5"/></svg>
        @else
            <svg class="size-12 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5M12 16v.2"/></svg>
        @endif
        <h1 class="mt-5 text-2xl font-bold tracking-tight">{{ $title }}</h1>
        <p class="mt-2 text-muted">{{ $text }}</p>
        @if ($state === 'paid')
            <dl class="mt-6 divide-y divide-line border-y border-line">
                <div class="flex justify-between gap-4 py-3"><dt class="text-muted">Amount</dt><dd class="font-semibold tabular-nums">{{ Money::format($payment->amount) }}</dd></div>
                <div class="flex justify-between gap-4 py-3"><dt class="text-muted">Paid with</dt><dd class="font-semibold">{{ $payment->detail ?? \App\Modules\Sales\Models\Payment::METHODS[$payment->provider] }}</dd></div>
                @if ($order)<div class="flex justify-between gap-4 py-3"><dt class="text-muted">Order</dt><dd class="font-semibold">{{ $order->number }}</dd></div>@endif
            </dl>
        @endif
        @if ($payment?->sandbox)<p class="mt-4 text-sm text-amber-800">Test mode: no real money was moved.</p>@endif
    </div>

    @if (! $counter)
        <div class="grid gap-3">
            @if ($retry && ! $refresh)<a href="{{ $retry }}" class="flex min-h-12 items-center justify-center rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Try again</a>@endif
            @if ($follow)<a href="{{ $follow }}" @class(['flex min-h-12 items-center justify-center rounded-lg px-5 font-semibold', 'bg-brand-600 text-white hover:bg-brand-700' => $good, 'border border-line bg-white hover:bg-canvas' => ! $good])>See your order</a>@endif
            <a href="{{ $home }}" class="flex min-h-12 items-center justify-center rounded-lg border border-line bg-white px-5 font-semibold hover:bg-canvas">Back to the shop</a>
        </div>
    @endif
</main>
</body>
</html>
