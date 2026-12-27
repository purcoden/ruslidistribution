@extends('layouts.app')

@php
    use App\Modules\Customers\Models\Customer;
    use App\Modules\Customers\Models\CustomerProfile;
@endphp
@section('title', $customer->name)

@section('content')
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('customers.index') }}" class="text-sm text-muted underline">← Customers</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $customer->name }}</h1>
            <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted">
                <span class="font-mono">{{ $profile->code }}</span><span aria-hidden="true">·</span><span>{{ Customer::TYPES[$customer->type] }}</span>
                @if ($customer->isGuest())<x-status tone="neutral">Guest</x-status>@endif
                @if ($profile->status !== 'active')<x-status :tone="$profile->statusTone()">{{ CustomerProfile::STATUSES[$profile->status] }}</x-status>@endif
            </p>
        </div>
        <div class="flex gap-2">
            @can('orders.create')<a href="{{ route('sales.orders.create', ['customer' => $customer->id]) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">New order</a>@endcan
            @if ($canUpdate)<a href="{{ route('customers.edit', $customer) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Edit</a>@endif
            @if ($canDelete)
                <form method="POST" action="{{ route('customers.destroy', $customer) }}" data-confirm-title="Remove {{ e($customer->name) }} from {{ e($activeCompany->name) }}?"
                      data-confirm-message="{{ $otherCompanies ? 'Their account stays for the other stores of the group.' : 'They are not a customer anywhere else, so their details are deleted.' }}" data-confirm-ok="Remove" data-danger data-loading-text="Removing…">
                    @csrf @method('DELETE')
                    <button class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-canvas">Remove</button>
                </form>
            @endif
        </div>
    </header>

    <div class="grid gap-5 lg:grid-cols-[1fr_1.2fr]">
        <section class="rounded-xl border border-line bg-white p-5" aria-labelledby="details-title">
            <h2 id="details-title" class="mb-3 font-semibold">Details</h2>
            <dl class="grid gap-3 text-sm">
                @if ($customer->contact_name)<div><dt class="text-xs text-muted">Contact</dt><dd class="font-medium">{{ $customer->contact_name }}</dd></div>@endif
                <div><dt class="text-xs text-muted">Email</dt><dd class="font-medium">@if ($email = $customer->contactEmail())<a href="mailto:{{ $email }}" class="underline">{{ $email }}</a>@else — @endif</dd></div>
                <div><dt class="text-xs text-muted">Phone</dt><dd class="font-medium">@if ($customer->phone)<a href="tel:{{ $customer->phone_digits }}" class="underline">{{ $customer->phone }}</a>@else — @endif</dd></div>
                @if ($customer->abn)<div><dt class="text-xs text-muted">ABN</dt><dd class="font-medium">{{ $customer->formattedAbn() }}</dd></div>@endif
                @if ($profile->notes)<div><dt class="text-xs text-muted">Notes</dt><dd class="whitespace-pre-line">{{ $profile->notes }}</dd></div>@endif
                <div>
                    <dt class="text-xs text-muted">Status</dt>
                    <dd class="mt-0.5"><x-status :tone="$profile->statusTone()">{{ CustomerProfile::STATUSES[$profile->status] }}</x-status></dd>
                </div>
                <div><dt class="text-xs text-muted">Customer since</dt><dd class="font-medium">{{ $profile->created_at->format('j M Y') }}@if ($otherCompanies) · also shops at {{ $otherCompanies }} other {{ Str::plural('store', $otherCompanies) }}@endif</dd></div>
            </dl>

            @if ($webAccount)
                <div class="mt-5 border-t border-line pt-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-semibold">Web store login</h3>
                            <p class="text-sm text-muted">{{ $webAccount->email }}</p>
                        </div>
                        <x-status :tone="$webAccount->statusTone()">{{ $webAccount::STATUSES[$webAccount->status] }}</x-status>
                    </div>
                    @if ($webAccount->status === 'pending')
                        <p class="mt-2 text-xs text-muted">They can't sign in to the web store until the login is approved. The customer status above is separate: it decides whether their orders need approval.</p>
                    @endif
                    @if ($canUpdate)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($webAccount->status !== 'active')
                                <form method="POST" action="{{ route('customers.accounts.approve', $webAccount) }}" data-confirm-title="Approve this login?" data-confirm-ok="Approve">@csrf<button class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Approve login</button></form>
                            @endif
                            @if ($webAccount->status !== 'disabled')
                                <form method="POST" action="{{ route('customers.accounts.disable', $webAccount) }}" data-confirm-title="Disable this login?" data-confirm-ok="Disable" data-danger>@csrf<button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">Disable login</button></form>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </section>

        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="addresses-title">
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                <h2 id="addresses-title" class="font-semibold">Delivery addresses</h2>
                @if ($canUpdate)<a href="{{ route('customers.addresses.create', $customer) }}" class="flex min-h-10 items-center text-sm font-semibold text-brand-700">+ Add</a>@endif
            </div>
            @if ($addresses->isEmpty())
                <p class="px-5 py-8 text-center text-sm text-muted">No addresses yet.</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($addresses as $address)
                        <x-mobile-card :href="$canUpdate ? route('customers.addresses.edit', [$customer, $address]) : null" :title="$address->label ?: $address->recipient"
                                       :subtitle="$address->oneLine()" :status="$address->is_default ? 'Default' : null" tone="info"
                                       :meta="[$address->label ? $address->recipient : null, $address->phone, $address->email, $address->instructions]">
                            @if ($canUpdate)
                                <x-slot:more>
                                    <x-action-sheet.item :href="route('customers.addresses.edit', [$customer, $address])">Edit</x-action-sheet.item>
                                    @unless ($address->is_default)
                                        <form method="POST" action="{{ route('customers.addresses.default', [$customer, $address]) }}" data-no-confirm data-loading-text="Saving…">@csrf<x-action-sheet.item>Make default</x-action-sheet.item></form>
                                    @endunless
                                    <form method="POST" action="{{ route('customers.addresses.destroy', [$customer, $address]) }}" data-confirm-title="Delete this address?" data-confirm-ok="Delete" data-danger>@csrf @method('DELETE')<x-action-sheet.item danger>Delete</x-action-sheet.item></form>
                                </x-slot:more>
                            @endif
                        </x-mobile-card>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
    @if ($pricing)
        <section class="rounded-xl border border-line bg-white" aria-labelledby="credit-title">
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                <h2 id="credit-title" class="font-semibold">Prices & credit</h2>
                @can('pricing.update')<a href="{{ route('customers.pricing.edit', $customer) }}" class="flex min-h-10 items-center text-sm font-semibold text-brand-700">Edit</a>@endcan
            </div>
            <dl class="grid grid-cols-2 gap-4 p-5 text-sm sm:grid-cols-4">
                <div><dt class="text-xs text-muted">Price level</dt><dd class="font-medium">{{ $profile->priceLevel?->name ?? 'Base prices' }}@if ($profile->priceLevel && ! $profile->priceLevel->active) <span class="text-muted">(inactive)</span>@endif
                    @if ($profile->level_locked)<span class="block text-xs font-normal text-muted">Locked</span>
                    @elseif ($next = $pricing['next'])<span class="block text-xs font-normal text-muted">{{ \App\Modules\Sales\Support\Tiers::amount($activeCompany, $next['have']) }} · {{ $next['level'] }} at {{ $next['by'] === 'spend' ? \App\Support\Money::format($next['need']) : (int) $next['need'] }}</span>@endif</dd></div>
                <div><dt class="text-xs text-muted">Payment term</dt><dd class="font-medium">{{ $pricing['term']?->name ?? '—' }}@unless ($profile->payment_term_id) <span class="text-muted">(default)</span>@endunless</dd></div>
                <div><dt class="text-xs text-muted">Credit limit</dt><dd class="font-medium tabular-nums">{{ $profile->credit_limit !== null ? \App\Support\Money::format($profile->credit_limit) : 'No limit' }}</dd></div>
                <div><dt class="text-xs text-muted">Over the limit</dt><dd class="font-medium">{{ CustomerProfile::creditPolicyLabel($profile, $activeCompany) }}</dd></div>
                <div class="col-span-2 sm:col-span-4"><dt class="text-xs text-muted">Special prices</dt><dd class="font-medium">{{ $pricing['special'] ? $pricing['special'].' '.Str::plural('item', $pricing['special']) : 'None' }}</dd></div>
            </dl>
        </section>
    @endif
    @if ($points)
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="points-title">
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-4">
                <h2 id="points-title" class="font-semibold">Points</h2>
                <p class="text-sm"><strong class="tabular-nums">{{ number_format($points['balance']) }}</strong> <span class="text-muted">· worth {{ \App\Support\Money::format($points['worth']) }} off</span></p>
            </div>
            @if ($points['entries']->isNotEmpty())
                <ul class="divide-y divide-line text-sm">
                    @foreach ($points['entries'] as $entry)
                        <li class="flex items-start justify-between gap-4 px-5 py-3">
                            <span class="min-w-0">{{ $entry->label() }}@if ($entry->order) · <a href="{{ route('sales.orders.show', $entry->order) }}" class="font-mono font-semibold hover:underline">{{ $entry->order->number }}</a>@endif
                                <span class="block text-muted">{{ $entry->created_at->format('j M Y') }}@if ($entry->creator) · {{ $entry->creator->name }}@endif @if ($entry->note) · {{ $entry->note }}@endif</span></span>
                            <span class="shrink-0 font-semibold tabular-nums {{ $entry->points > 0 ? 'text-emerald-700' : '' }}">{{ $entry->points > 0 ? '+' : '−' }}{{ number_format(abs($entry->points)) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @can('pricing.update')
                <form method="POST" action="{{ route('customers.points.store', $customer) }}" class="grid items-start gap-4 border-t border-line p-5 sm:grid-cols-[9rem_1fr_auto]" data-no-confirm data-loading-text="Saving…" data-error-title="Check the points">
                    @csrf
                    <x-field name="points" label="Give points" type="number" step="1" required placeholder="e.g. 50" hint="−50 takes them." />
                    <x-field name="note" label="Reason" maxlength="190" required placeholder="e.g. Late delivery" hint="Only staff see this." />
                    <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas sm:mt-[26px]">Save</button>
                </form>
            @endcan
        </section>
    @endif
    @if ($referrals)
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="referrals-title">
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-4">
                <h2 id="referrals-title" class="font-semibold">Referrals</h2>
                <p class="text-sm text-muted">Their code <strong class="font-mono text-ink">{{ $profile->referral_code }}</strong></p>
            </div>
            <dl class="flex flex-wrap gap-x-8 gap-y-4 p-5 text-sm">
                <div><dt class="text-xs text-muted">Referred by</dt><dd class="font-medium">@if ($referrals['by'])<a href="{{ route('customers.show', $referrals['by']->customer_id) }}" class="hover:underline">{{ $referrals['by']->customer->name }}</a>@else Nobody @endif</dd></div>
                @foreach ($referrals['levels'] as $level)
                    <div><dt class="text-xs text-muted">Level {{ $level['level'] }}</dt><dd class="font-medium tabular-nums">{{ $level['people'] }} {{ Str::plural('person', $level['people']) }} · {{ number_format($level['points']) }} points</dd></div>
                @endforeach
            </dl>
            @if ($referrals['friends']->isNotEmpty())
                <ul class="divide-y divide-line border-t border-line text-sm" aria-label="People they referred">
                    @foreach ($referrals['friends'] as $friend)
                        <li class="flex items-center justify-between gap-4 px-5 py-3">
                            <a href="{{ route('customers.show', $friend->customer_id) }}" class="min-w-0 truncate font-medium hover:underline">{{ $friend->customer->name }}</a>
                            <span class="shrink-0 text-muted">{{ $friend->bought ? 'Has bought' : 'Not bought yet' }}@if ($friend->referred_at) · {{ $friend->referred_at->format('j M Y') }}@endif</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @can('pricing.update')
                <form method="POST" action="{{ route('customers.referrer.update', $customer) }}" class="grid items-start gap-4 border-t border-line p-5 sm:grid-cols-[1fr_auto]" data-no-confirm data-loading-text="Saving…" data-error-title="Check the code">
                    @csrf @method('PUT')
                    <x-field name="referrer" label="Referred by" maxlength="30" :value="$referrals['by']?->code" placeholder="Customer or referral code, e.g. C00012" hint="Counts for invoices from now on. Empty: nobody." />
                    <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas sm:mt-[26px]">Save</button>
                </form>
            @endcan
        </section>
    @endif
    <p class="text-xs text-muted">Orders and invoices for this customer appear here from the sales stage.</p>
</div>
@endsection
