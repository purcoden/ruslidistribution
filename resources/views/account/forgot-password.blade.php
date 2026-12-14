@extends('layouts.guest')

@section('title', 'Lupa kata sandi')

@section('content')
<form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4">
    @csrf
    <h2 class="text-2xl font-bold tracking-tight">Lupa kata sandi</h2>
    <p class="-mt-2 text-sm text-muted">Masukkan email akun Anda. Kami kirim tautan untuk membuat kata sandi baru.</p>
    <x-field name="email" label="Email" type="email" required autofocus autocomplete="username" />
    <button class="min-h-12 rounded-lg bg-brand-600 text-base font-semibold text-white hover:bg-brand-700">Kirim tautan</button>
</form>
@endsection
