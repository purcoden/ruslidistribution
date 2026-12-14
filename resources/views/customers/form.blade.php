@extends('layouts.app')

@php($editing = $customer->exists)
@section('title', $editing ? 'Ubah customer' : 'Customer baru')

@section('content')
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header>
        <a href="{{ $editing ? route('customers.show', $customer) : route('customers.index') }}" class="text-sm text-muted underline">← Kembali</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Ubah '.$customer->name : 'Customer baru' }}</h1>
    </header>

    <form method="POST" action="{{ $editing ? route('customers.update', $customer) : route('customers.store') }}" class="flex flex-col gap-5">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-duplicate-warning />

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
            <h2 class="font-semibold sm:col-span-2">Identitas</h2>
            <x-select name="entity_type" label="Jenis" required :options="collect($entityTypes)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" :value="$customer->entity_type?->value ?? 'company'" />
            <x-field name="name" label="Nama" required :value="$customer->name" />
            <x-field name="npwp" label="NPWP" inputmode="numeric" hint="15 atau 16 digit. Tanda baca diabaikan." :value="$customer->npwp" />
            <x-field name="industry" label="Industri" :value="$customer->industry" placeholder="Manufaktur, Trading, Exim" />
            <x-select name="tier" label="Tier" placeholder="Belum ditentukan" :options="collect($tiers)->mapWithKeys(fn ($t) => [$t->value => $t->value])->all()" :value="$customer->tier?->value" />
            <x-field name="city" label="Kota" :value="$customer->city" />
            <x-textarea name="address" label="Alamat" class="sm:col-span-2" :value="$customer->address" />
        </section>

        @unless ($editing)
            <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
                <h2 class="font-semibold sm:col-span-2">PIC pertama <span class="text-sm font-normal text-muted">(opsional, bisa ditambah nanti)</span></h2>
                <x-field name="contact_name" label="Nama PIC" />
                <x-field name="contact_title" label="Jabatan" />
                <x-field name="contact_phone" label="Telepon" inputmode="tel" />
                <x-field name="contact_whatsapp" label="WhatsApp" inputmode="tel" />
                <x-field name="contact_email" label="Email" type="email" class="sm:col-span-2" />
            </section>
        @endunless

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
            <h2 class="font-semibold sm:col-span-2">Atribut logistik</h2>
            <fieldset class="sm:col-span-2">
                <legend class="mb-1 text-sm font-medium">Moda transportasi</legend>
                <div class="flex flex-wrap gap-x-5">
                    @foreach (['sea' => 'Laut', 'air' => 'Udara', 'land' => 'Darat'] as $value => $label)
                        <label class="flex min-h-11 items-center gap-2 text-sm">
                            <input type="checkbox" name="transport_modes[]" value="{{ $value }}" class="size-5 rounded border-line text-brand-600"
                                   @checked(in_array($value, old('transport_modes', $customer->transport_modes ?? []), true))>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <x-field name="main_ports" label="Pelabuhan utama" hint="Pisahkan dengan koma." :value="implode(', ', (array) old('main_ports', $customer->main_ports ?? []))" />
            <x-field name="commodities" label="Komoditas" hint="Pisahkan dengan koma." :value="implode(', ', (array) old('commodities', $customer->commodities ?? []))" />
            <x-field name="contract_ends_on" label="Kontrak berakhir" type="date" :value="$customer->contract_ends_on?->format('Y-m-d')" />
            <x-field name="last_order_on" label="Order terakhir" type="date" :value="$customer->last_order_on?->format('Y-m-d')" />
        </section>

        @unless ($restricted)
            <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-3">
                <h2 class="font-semibold sm:col-span-3">Kepemilikan</h2>
                <x-select name="branch_id" label="Cabang" placeholder="Tanpa cabang" :options="$branches->pluck('name', 'id')->all()" :value="$customer->branch_id" />
                <x-select name="owner_id" label="Sales pemilik" placeholder="Belum ditugaskan" :options="$owners->pluck('name', 'id')->all()" :value="$customer->owner_id" />
                <x-select name="status" label="Status" :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$customer->status?->value ?? 'prospect'" />
            </section>
        @endunless

        <div class="flex gap-3">
            <button type="submit" class="min-h-12 rounded-lg bg-brand-600 px-6 font-semibold text-white hover:bg-brand-700">Simpan</button>
            <a href="{{ $editing ? route('customers.show', $customer) : route('customers.index') }}" class="flex min-h-12 items-center rounded-lg border border-line bg-white px-6 font-medium">Batal</a>
        </div>
    </form>
</div>
@endsection
