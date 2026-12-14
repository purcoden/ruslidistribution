@extends('layouts.app')

@section('title', 'Change password')

@section('content')
<div class="mx-auto flex max-w-md flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Change password</h1>
        @if ($forced)<p class="mt-1 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">Your password is temporary. Please change it before continuing.</p>@endif
    </header>
    <form method="POST" action="{{ route('account.password.update') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-white p-5" data-no-confirm data-loading-text="Saving password…" data-error-title="Password not changed">
        @csrf @method('PUT')
        <x-field name="current_password" label="Current password" type="password" required autocomplete="current-password" />
        <x-field name="password" label="New password" type="password" required autocomplete="new-password" hint="At least 12 characters with upper and lower case letters and a number. It must not appear in a known data breach." />
        <x-field name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" />
        <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save</button>
    </form>
</div>
@endsection
