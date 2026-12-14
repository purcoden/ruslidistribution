@extends('layouts.guest')

@section('title', 'Reset password')

@section('content')
<form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4" data-no-confirm data-loading-text="Saving password…" data-error-title="Password not reset">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <h2 class="text-2xl font-bold tracking-tight">Set a new password</h2>
    <x-field name="email" label="Email" type="email" required :value="$email" autocomplete="username" />
    <x-field name="password" label="New password" type="password" required autocomplete="new-password" hint="At least 12 characters with upper and lower case letters and a number. It must not appear in a known data breach." />
    <x-field name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" />
    <button class="min-h-12 rounded-lg bg-brand-600 text-base font-semibold text-white hover:bg-brand-700">Save password</button>
</form>
@endsection
