@extends('layouts.app')
@section('title', 'Web store logins')
@section('content')
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header><a href="{{ route('customers.index') }}" class="text-sm text-muted hover:underline">← Customers</a>
        <h1 class="text-2xl font-bold tracking-tight">Web store logins</h1><p class="text-muted">Trade customers who applied to order online. New customers start “on hold”, so their orders need approval until you set them to Active on the customer page.</p></header>
    @forelse ($accounts as $a)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-white p-3">
            <div><a href="{{ route('customers.show', $a->customer_id) }}" class="font-semibold underline">{{ $a->customer->name }}</a><p class="text-sm text-muted">{{ $a->name }} · {{ $a->email }}@if ($a->customer->abn) · ABN {{ $a->customer->abn }}@endif</p></div>
            <div class="flex items-center gap-2"><x-status :tone="$a->statusTone()">{{ $a::STATUSES[$a->status] }}</x-status>
                @if ($canEdit)
                    @if ($a->status !== 'active')<form method="POST" action="{{ route('customers.accounts.approve', $a) }}" data-confirm-title="Approve this login?" data-confirm-ok="Approve">@csrf<button class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Approve</button></form>@endif
                    @if ($a->status !== 'disabled')<form method="POST" action="{{ route('customers.accounts.disable', $a) }}" data-confirm-title="Disable this login?" data-confirm-ok="Disable" data-danger>@csrf<button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">Disable</button></form>@endif
                @endif
            </div>
        </div>
    @empty
        <p class="py-10 text-center text-muted">No one has applied yet.</p>
    @endforelse
    {{ $accounts->links() }}
</div>
@endsection
