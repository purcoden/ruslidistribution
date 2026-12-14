@extends('layouts.guest')

@section('title', 'Atur ulang kata sandi')

@section('content')
<form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <h2 class="text-2xl font-bold tracking-tight">Buat kata sandi baru</h2>
    <x-field name="email" label="Email" type="email" required :value="$email" autocomplete="username" />
    <x-field name="password" label="Kata sandi baru" type="password" required autocomplete="new-password" hint="Minimal 12 karakter, huruf besar dan kecil, angka, dan belum pernah bocor." />
    <x-field name="password_confirmation" label="Ulangi kata sandi baru" type="password" required autocomplete="new-password" />
    <button class="min-h-12 rounded-lg bg-brand-600 text-base font-semibold text-white hover:bg-brand-700">Simpan kata sandi</button>
</form>
@endsection
