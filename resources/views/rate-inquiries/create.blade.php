@extends('layouts.app')

@section('title', 'Minta harga')

@section('content')
<div class="mx-auto flex max-w-2xl flex-col gap-5">
    <header>
        <a href="{{ route('rate-inquiries.index') }}" class="text-sm text-muted underline">← Rate Inquiry</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Minta harga ke pricing</h1>
    </header>

    @include('rate-inquiries._form')
</div>
@endsection
