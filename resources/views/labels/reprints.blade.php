@extends('layouts.app')

@section('title', 'Labels to reprint')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header class="flex flex-col gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Labels to reprint</h1>
            <p class="text-muted">Selling prices that changed since their shelf label or price tag was printed. Printing them from here clears them.</p>
        </div>
        <x-section-tabs group="labels" active="labels.reprints" />
    </header>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="reprint-title">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <h2 id="reprint-title" class="font-semibold">{{ $reprints->count() }} {{ Str::plural('item', $reprints->count()) }}</h2>
            @if ($reprints->isNotEmpty())
                <div class="flex gap-2">
                    <form method="POST" action="{{ route('labels.reprints.clear') }}" data-confirm-title="Clear the list?" data-confirm-message="Use this when the labels were printed another way." data-confirm-ok="Clear" data-danger data-loading-text="Clearing…">
                        @csrf @method('DELETE')
                        <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">Clear all</button>
                    </form>
                    <a href="{{ route('labels.print', ['reprint' => 1]) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Print all</a>
                </div>
            @endif
        </div>

        @if ($reprints->isEmpty())
            <p class="px-5 py-12 text-center text-sm text-muted">All shelf labels are up to date.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($reprints as $r)
                    <x-mobile-card :href="route('products.show', $r->variant->product_id)" :title="$r->variant->product->name" class="lg:px-5"
                                   :subtitle="$r->variant->sku.($r->variant->optionLabel() ? ' · '.$r->variant->optionLabel() : '')"
                                   :meta="['Changed '.$r->updated_at->diffForHumans().($r->changer ? ' by '.$r->changer->name : '')]"
                                   :figure="\App\Support\Money::format($r->old_price).' → '.\App\Support\Money::format($r->new_price)">
                        <x-slot:more>
                            <form method="POST" action="{{ route('labels.reprints.destroy', $r) }}" data-no-confirm data-loading-text="Removing…">
                                @csrf @method('DELETE')
                                <x-action-sheet.item>Remove from list</x-action-sheet.item>
                            </form>
                        </x-slot:more>
                    </x-mobile-card>
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
