@extends('layouts.app')

@section('title', 'Opportunity baru')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <a href="{{ route('pipeline.index') }}" class="text-sm text-muted underline">← Pipeline</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $customer ? 'Opportunity untuk '.$customer->name : 'Lead baru' }}</h1>
        <p class="text-muted">{{ $customer ? 'Customer sudah ada di sistem.' : 'Customer baru dibuat bersama lead ini. Tanpa sales pemilik, lead masuk ke Inbox Lead.' }}</p>
    </header>

    <form method="POST" action="{{ route('opportunities.store') }}" class="flex flex-col gap-5">
        @csrf
        <x-duplicate-warning />

        @if ($customer)
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
        @else
            <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
                <h2 class="font-semibold sm:col-span-2">Customer</h2>
                <x-field name="customer_name" label="Nama" required />
                <x-select name="customer_entity_type" label="Jenis" :options="['company' => 'Perusahaan', 'person' => 'Perorangan']" value="company" />
                <x-field name="customer_industry" label="Industri" />
                <x-field name="customer_city" label="Kota" />
                <x-field name="contact_name" label="Nama PIC" />
                <x-field name="contact_phone" label="Telepon" inputmode="tel" />
                <x-field name="contact_whatsapp" label="WhatsApp" inputmode="tel" />
                <x-field name="contact_email" label="Email" type="email" />
            </section>
        @endif

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
            <h2 class="font-semibold sm:col-span-2">Opportunity</h2>
            <x-field name="title" label="Judul" required class="sm:col-span-2" :value="$customer ? 'Penawaran '.$customer->name : null" />
            <fieldset class="sm:col-span-2">
                <legend class="mb-1 text-sm font-medium">Layanan</legend>
                <div class="flex flex-wrap gap-x-5">
                    @foreach ($services as $value => $label)
                        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="service_types[]" value="{{ $value }}" @checked(in_array($value, old('service_types', []), true)) class="size-5 rounded border-line text-brand-600">{{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            <x-field name="est_value_idr" label="Perkiraan nilai (Rp)" x-money inputmode="numeric" hint="Boleh dikosongkan dulu." />
            <x-select name="source_id" label="Sumber lead" placeholder="Tidak diketahui" :options="$sources->pluck('name', 'id')->all()" />
            <x-select name="branch_id" label="Cabang" placeholder="Tanpa cabang" :options="$branches->pluck('name', 'id')->all()" :value="$customer?->branch_id" />
            @if ($owners->isNotEmpty())
                <x-select name="owner_id" label="Sales pemilik" placeholder="Masuk Inbox Lead" :options="$owners->pluck('name', 'id')->all()" />
            @endif
        </section>

        <div class="flex gap-3">
            <button type="submit" class="min-h-12 rounded-lg bg-brand-600 px-6 font-semibold text-white hover:bg-brand-700">Simpan</button>
            <a href="{{ route('pipeline.index') }}" class="flex min-h-12 items-center rounded-lg border border-line bg-white px-6 font-medium">Batal</a>
        </div>
    </form>
</div>
@endsection
