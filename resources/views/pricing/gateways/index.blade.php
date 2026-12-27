@extends('layouts.app')

@section('title', 'Card & online payments')

@section('content')
@php
    $save = 'min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700';
    $state = fn ($account) => match (true) {
        ! $account => ['neutral', 'Not set up'],
        $account->sandbox => ['warning', 'Test mode'],
        (bool) ($account->setting('online') || $account->setting('counter')) => ['success', 'On'],
        default => ['neutral', 'Off'],
    };
    $field = 'h-11 rounded-lg border border-line bg-white px-3 text-base focus:border-brand-600 focus:ring-0';
    $terminal = $square?->setting('terminal');
@endphp
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
        <p class="text-muted">For {{ $company->name }}. Each company gets paid into its own accounts.</p>
    </header>

    <x-section-tabs group="settings" active="settings.gateways.index" />

    @if ($production && ($square?->sandbox || $paypal?->sandbox))
        <p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">Test mode takes no real money, so this live site doesn’t offer it to customers. Switch to live mode with your live keys.</p>
    @endif

    {{-- Square --}}
    <section class="rounded-xl border border-line bg-white" aria-labelledby="square-title">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div><h2 id="square-title" class="font-semibold">Visa and Mastercard through Square</h2><p class="text-sm text-muted">Online on Square’s own payment page. At the counter with a QR code or a Square Terminal. Apple Pay and Google Pay work too.</p></div>
            <x-status :tone="$state($square)[0]">{{ $state($square)[1] }}</x-status>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.gateways.square') }}" class="grid gap-5 p-5" data-no-confirm data-loading-text="Checking with Square…" data-error-title="Square isn’t connected">
                @csrf @method('PUT')
                <div class="grid gap-4 sm:grid-cols-[10rem_1fr]">
                    <x-select name="square_mode" label="Mode" :options="['live' => 'Live', 'test' => 'Test (sandbox)']" :value="$square?->sandbox ? 'test' : 'live'" />
                    <div class="flex flex-col gap-1.5">
                        <label for="access_token" class="text-sm font-medium">Access token</label>
                        <input id="access_token" name="access_token" type="password" autocomplete="off" spellcheck="false" maxlength="500" placeholder="{{ $square ? 'Saved. Paste a new one to replace it' : '' }}" aria-describedby="access_token-hint" class="{{ $field }} @error('access_token') border-red-500 @enderror">
                        <p id="access_token-hint" class="text-xs text-muted">In the <a href="https://developer.squareup.com/apps" target="_blank" rel="noopener" class="underline">Square Developer Console</a>: create an application, open Credentials and copy the access token for the same mode.</p>
                        @error('access_token')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>
                @if (count($square?->setting('locations', []) ?? []) > 1)
                    <x-select name="location_id" label="Square location" :options="$square->setting('locations')" :value="$square->setting('location_id')" hint="Payments of this company show up under this location in Square." />
                @endif
                <fieldset class="divide-y divide-line rounded-lg border border-line">
                    <legend class="sr-only">Where to take cards</legend>
                    <label class="flex cursor-pointer items-center justify-between gap-4 px-3 py-2.5"><span><span class="block text-sm font-medium">At online checkout</span><span class="block text-[13px] text-muted">Orders wait until the card is charged.</span></span><input type="checkbox" name="square_online" value="1" class="switch shrink-0" @checked($square ? $square->setting('online') : true)></label>
                    <label class="flex cursor-pointer items-center justify-between gap-4 px-3 py-2.5"><span><span class="block text-sm font-medium">At the counter</span><span class="block text-[13px] text-muted">“Scan to pay” in the point of sale: customers scan a QR code with their phone. No machine needed.</span></span><input type="checkbox" name="square_counter" value="1" class="switch shrink-0" @checked($square ? $square->setting('counter') : true)></label>
                </fieldset>
                <div><button class="{{ $save }}">{{ $square ? 'Save' : 'Connect Square' }}</button></div>
            </form>

            @if ($square?->setting('counter'))
                <div class="border-t border-line p-5" id="terminal">
                    <h3 class="text-sm font-semibold">Square Terminal <span class="font-normal text-muted">(optional)</span></h3>
                    @if ($square->sandbox)
                        <p class="mt-1 text-sm text-muted">Test mode uses Square’s stand-in terminal, which approves amounts up to $25. Pair your own in live mode.</p>
                    @elseif ($terminal['device_id'] ?? null)
                        <p class="mt-1 text-sm text-muted">Paired. The point of sale sends the amount to it.</p>
                    @elseif ($terminal)
                        <p class="mt-1 text-sm text-muted">On the terminal, sign in with a device code and type:</p>
                        <p class="mt-2 font-mono text-2xl font-bold tracking-widest">{{ $terminal['code'] }}</p>
                        @if ($pairBy)<p class="mt-1 text-sm text-muted">{{ $pairBy->isPast() ? 'This code has expired.' : 'Use it before '.$pairBy->format('d/m/Y H:i').'.' }}</p>@endif
                    @else
                        <p class="mt-1 text-sm text-muted">For customers who tap or insert their card. The point of sale sends the amount to the machine.</p>
                    @endif
                    @error('terminal')<p class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                    @if (! $square->sandbox)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($terminal && ! ($terminal['device_id'] ?? null))
                                <form method="POST" action="{{ route('settings.gateways.pair') }}" data-no-confirm data-loading-text="Checking…" data-error-title="Not paired yet">@csrf<button class="{{ $save }}">I’ve typed it in</button></form>
                            @endif
                            <form method="POST" action="{{ route('settings.gateways.pair') }}" data-no-confirm data-loading-text="Asking Square…" data-error-title="No code">@csrf<input type="hidden" name="new" value="1"><button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">{{ $terminal ? 'New code' : 'Pair a terminal' }}</button></form>
                        </div>
                    @endif
                </div>
            @endif
        @endif
        @include('pricing.gateways.disconnect', ['account' => $square, 'provider' => 'square', 'label' => 'Square'])
    </section>

    {{-- PayPal --}}
    <section class="rounded-xl border border-line bg-white" aria-labelledby="paypal-title">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div><h2 id="paypal-title" class="font-semibold">PayPal</h2><p class="text-sm text-muted">Customers pay on paypal.com and come back to the shop.</p></div>
            <x-status :tone="$state($paypal)[0]">{{ $state($paypal)[1] }}</x-status>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.gateways.paypal') }}" class="grid gap-5 p-5" data-no-confirm data-loading-text="Checking with PayPal…" data-error-title="PayPal isn’t connected">
                @csrf @method('PUT')
                <div class="grid gap-4 sm:grid-cols-[10rem_1fr]">
                    <x-select name="paypal_mode" label="Mode" :options="['live' => 'Live', 'test' => 'Test (sandbox)']" :value="$paypal?->sandbox ? 'test' : 'live'" />
                    <x-field name="client_id" label="Client ID" :value="$paypal?->credential('client_id')" required maxlength="200" autocomplete="off" spellcheck="false" />
                    <div class="flex flex-col gap-1.5 sm:col-start-2">
                        <label for="client_secret" class="text-sm font-medium">Secret</label>
                        <input id="client_secret" name="client_secret" type="password" autocomplete="off" maxlength="200" placeholder="{{ $paypal ? 'Saved. Paste a new one to replace it' : '' }}" aria-describedby="client_secret-hint" class="{{ $field }} @error('client_secret') border-red-500 @enderror">
                        <p id="client_secret-hint" class="text-xs text-muted">In the <a href="https://developer.paypal.com/dashboard/applications" target="_blank" rel="noopener" class="underline">PayPal Developer Dashboard</a>: open Apps & Credentials, choose the same mode and create an app.</p>
                        @error('client_secret')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>
                <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5"><span class="text-sm font-medium">Offer at online checkout</span><input type="checkbox" name="paypal_online" value="1" class="switch shrink-0" @checked($paypal ? $paypal->setting('online') : true)></label>
                <div><button class="{{ $save }}">{{ $paypal ? 'Save' : 'Connect PayPal' }}</button></div>
            </form>
        @endif
        @include('pricing.gateways.disconnect', ['account' => $paypal, 'provider' => 'paypal', 'label' => 'PayPal'])
    </section>

    {{-- Wise --}}
    <section class="rounded-xl border border-line bg-white" aria-labelledby="wise-title">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div><h2 id="wise-title" class="font-semibold">Wise</h2><p class="text-sm text-muted">Customers pay through your Wise link. Wise doesn’t tell this app who paid, so you record these payments yourself: open the order and choose Record payment.</p></div>
            <x-status :tone="$state($wise)[0]">{{ $state($wise)[1] }}</x-status>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.gateways.wise') }}" class="grid gap-5 p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the link">
                @csrf @method('PUT')
                <x-field name="wise_link" label="Wise payment link" type="url" :value="$wise?->setting('link')" required maxlength="300" autocomplete="off" placeholder="https://wise.com/pay/…" hint="In your Wise Business account, create a payment link that can be used more than once, without a fixed amount." />
                <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5"><span class="text-sm font-medium">Offer at online checkout</span><input type="checkbox" name="wise_online" value="1" class="switch shrink-0" @checked($wise ? $wise->setting('online') : true)></label>
                <div><button class="{{ $save }}">Save</button></div>
            </form>
        @endif
        @if ($wiseQr)
            <details class="border-t border-line px-5 py-3 text-sm"><summary class="min-h-11 cursor-pointer py-3 font-medium">QR code for the counter</summary>
                <img src="{{ $wiseQr }}" alt="QR code of your Wise link" class="size-48 rounded-lg border border-line"><p class="mt-2 text-muted">Print it, or let customers scan it from the screen. Check that the money is in before you hand over the goods.</p>
            </details>
        @endif
        @include('pricing.gateways.disconnect', ['account' => $wise, 'provider' => 'wise', 'label' => 'Wise'])
    </section>
</div>
@endsection
