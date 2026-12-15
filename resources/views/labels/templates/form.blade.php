@extends('layouts.app')

@section('title', $editing ? 'Edit '.$template->name : 'Add label template')

@php
    $sheets = collect(\App\Modules\Labels\Models\LabelTemplate::SHEETS)->map(fn ($s) => ['label' => $s[0], 'columns' => $s[1], 'rows' => $s[2], 'label_width' => $s[3], 'label_height' => $s[4], 'margin_top' => $s[5], 'margin_left' => $s[6], 'gap_x' => $s[7], 'gap_y' => $s[8]]);
    $mm = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp

@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-5">
    <header>
        <a href="{{ route('labels.templates.index') }}" class="text-sm text-muted underline">← Label templates</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Edit '.$template->name : 'Add label template' }}</h1>
    </header>

    <form method="POST" action="{{ $editing ? route('labels.templates.update', $template) : route('labels.templates.store') }}"
          x-data="{ paper: @js(old('paper', $template->paper)), kind: @js(old('kind', $template->kind)), sheets: @js($sheets),
                    apply(key) { const s = this.sheets[key]; if (!s) return; for (const f of ['columns','rows','label_width','label_height','margin_top','margin_left','gap_x','gap_y']) this.$refs[f].value = s[f]; } }"
          class="flex flex-col gap-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the template">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5">
            <x-field name="name" label="Name" required :value="$template->name" maxlength="80" placeholder="e.g. Shelf label · A4 21" />
            <x-select name="kind" label="Label" :options="\App\Modules\Labels\Models\LabelTemplate::KINDS" :value="$template->kind" x-model="kind"
                      hint="Shelf labels and price tags always show the price. Carton labels show the pack and batch." />
            <x-select name="paper" label="Paper" :options="\App\Modules\Labels\Models\LabelTemplate::PAPERS" :value="$template->paper" x-model="paper" />
        </section>

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5" aria-labelledby="size-title">
            <div>
                <h2 id="size-title" class="font-semibold">Size (mm)</h2>
                <p class="text-sm text-muted" x-show="paper === 'roll'">One label per page, the page the size of the label.</p>
            </div>
            <label class="flex flex-col gap-1.5" x-show="paper === 'sheet'">
                <span class="text-sm font-medium">Fill from a common sheet</span>
                <select @change="apply($event.target.value); $event.target.value = ''" class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                    <option value="">Choose…</option>
                    @foreach ($sheets as $key => $s)<option value="{{ $key }}">{{ $s['label'] }}</option>@endforeach
                </select>
            </label>
            <div class="grid grid-cols-2 gap-4">
                <x-field name="label_width" label="Label width" type="number" required :value="$mm($template->label_width)" step="0.01" min="10" inputmode="decimal" x-ref="label_width" />
                <x-field name="label_height" label="Label height" type="number" required :value="$mm($template->label_height)" step="0.01" min="10" inputmode="decimal" x-ref="label_height" />
            </div>
            <template x-if="paper === 'sheet'">
                <div class="grid grid-cols-2 gap-4">
                    <x-field name="columns" label="Across" type="number" required :value="$template->columns" min="1" max="12" inputmode="numeric" x-ref="columns" />
                    <x-field name="rows" label="Down" type="number" required :value="$template->rows" min="1" max="30" inputmode="numeric" x-ref="rows" />
                    <x-field name="margin_top" label="Top margin" type="number" required :value="$mm($template->margin_top)" step="0.01" min="0" inputmode="decimal" x-ref="margin_top" />
                    <x-field name="margin_left" label="Left margin" type="number" required :value="$mm($template->margin_left)" step="0.01" min="0" inputmode="decimal" x-ref="margin_left" />
                    <x-field name="gap_x" label="Gap across" type="number" required :value="$mm($template->gap_x)" step="0.01" min="0" inputmode="decimal" x-ref="gap_x" />
                    <x-field name="gap_y" label="Gap down" type="number" required :value="$mm($template->gap_y)" step="0.01" min="0" inputmode="decimal" x-ref="gap_y" />
                </div>
            </template>
        </section>

        <section class="grid gap-3 rounded-xl border border-line bg-white p-5" aria-label="On the label">
            @foreach ([
                'show_price' => ['Price', 'Selling price including GST. Off by default on item stickers, so a price change only needs new shelf labels.'],
                'show_unit_price' => ['Unit price', 'e.g. $2.40 per kg, from the product’s net content.'],
                'show_batch' => ['Batch & expiry', 'When the item is tracked and a batch is chosen.'],
                'active' => ['Active', 'Inactive templates aren’t offered when printing.'],
            ] as $field => [$title, $help])
                <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
                    <span><span class="block text-sm font-medium">{{ $title }}</span><span class="block text-[13px] text-muted">{{ $help }}</span></span>
                    <input type="hidden" name="{{ $field }}" value="0">
                    <input type="checkbox" name="{{ $field }}" value="1" class="switch" @checked(old($field, $template->{$field}))>
                </label>
            @endforeach
        </section>

        <div class="flex items-center justify-between gap-3">
            <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save' : 'Add template' }}</button>
        </div>
    </form>

    @if ($editing)
        <form method="POST" action="{{ route('labels.templates.destroy', $template) }}" data-confirm-title="Delete {{ e($template->name) }}?" data-confirm-message="Labels already printed aren’t affected." data-confirm-ok="Delete" data-danger data-loading-text="Deleting…">
            @csrf @method('DELETE')
            <button class="text-sm font-semibold text-red-700 underline">Delete template</button>
        </form>
    @endif
</div>
@endsection
