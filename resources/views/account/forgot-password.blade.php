@extends('layouts.guest')

@section('title', 'Forgot password')

@section('content')
<form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4">
    @csrf
    <h2 class="text-2xl font-bold tracking-tight">Forgot your password?</h2>
    <p class="-mt-2 text-sm text-muted">Enter your account email and we'll send you a link to set a new password.</p>
    <x-field name="email" label="Email" type="email" required autofocus autocomplete="username" />
    <button class="min-h-12 rounded-lg bg-brand-600 text-base font-semibold text-white hover:bg-brand-700">Send reset link</button>
</form>
@endsection
