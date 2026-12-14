@extends('layouts.app')

@section('title', 'Ganti kata sandi')

@section('content')
<div class="mx-auto flex max-w-md flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Ganti kata sandi</h1>
        @if ($forced)<p class="mt-1 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">Kata sandi Anda bersifat sementara. Ganti dulu sebelum melanjutkan.</p>@endif
    </header>
    <form method="POST" action="{{ route('account.password.update') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-white p-5">
        @csrf @method('PUT')
        <x-field name="current_password" label="Kata sandi saat ini" type="password" required autocomplete="current-password" />
        <x-field name="password" label="Kata sandi baru" type="password" required autocomplete="new-password" hint="Minimal 12 karakter, huruf besar dan kecil, angka, dan belum pernah bocor." />
        <x-field name="password_confirmation" label="Ulangi kata sandi baru" type="password" required autocomplete="new-password" />
        <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Simpan</button>
    </form>
</div>
@endsection
