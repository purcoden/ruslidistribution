@extends('store.layout')
@section('title', 'Trade account')
@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-4 rounded-xl border border-line bg-white p-5">
    <div><h1 class="text-xl font-bold">Apply for a trade account</h1><p class="text-sm text-muted">We check every application before it can order. You’ll hear from us once it’s approved.</p></div>
    <form method="POST" action="{{ route('store.register.store') }}" class="grid gap-4 sm:grid-cols-2" data-no-confirm data-loading-text="Sending…">
        @csrf
        <x-field class="sm:col-span-2" name="business" label="Business name" required />
        <x-field name="abn" label="ABN" required inputmode="numeric" hint="11 digits" />
        <x-field name="name" label="Your name" required />
        <x-field name="email" label="Email" type="email" required inputmode="email" />
        <x-field name="phone" label="Phone" type="tel" required inputmode="tel" />
        <x-field class="sm:col-span-2" name="address_line" label="Delivery address" required />
        <x-field name="suburb" label="Suburb" required />
        <div class="grid grid-cols-2 gap-3">
            <x-select name="state" label="State" required :options="$states" />
            <x-field name="postcode" label="Postcode" required inputmode="numeric" />
        </div>
        <x-field name="password" label="Password" type="password" required hint="At least 10 characters with letters and numbers" />
        <x-field name="password_confirmation" label="Repeat password" type="password" required />
        <button class="min-h-12 rounded-lg bg-brand-600 font-semibold text-white hover:bg-brand-700 sm:col-span-2">Send application</button>
    </form>
    <p class="text-center text-sm text-muted"><a href="{{ route('store.login') }}" class="font-medium text-brand-700 hover:underline">Back to sign in</a></p>
</div>
@endsection
