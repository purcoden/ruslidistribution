@extends('store.layout')
@section('title', 'Sign in')
@section('content')
<div class="mx-auto flex max-w-sm flex-col gap-4 rounded-xl border border-line bg-white p-5">
    <h1 class="text-xl font-bold">Trade sign in</h1>
    <form method="POST" action="{{ route('store.login.store') }}" class="flex flex-col gap-4" data-no-confirm data-loading-text="Signing in…">
        @csrf
        <x-field name="email" label="Email" type="email" required inputmode="email" />
        <x-field name="password" label="Password" type="password" required />
        <button class="min-h-12 rounded-lg bg-brand-600 font-semibold text-white hover:bg-brand-700">Sign in</button>
    </form>
    <p class="text-center text-sm text-muted">New business? <a href="{{ route('store.register') }}" class="font-medium text-brand-700 hover:underline">Apply for a trade account</a></p>
</div>
@endsection
