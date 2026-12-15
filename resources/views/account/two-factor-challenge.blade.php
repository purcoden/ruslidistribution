@extends('layouts.guest')

@section('title', 'Two-factor authentication')

@section('content')
<div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }" class="flex flex-col gap-4">
    <div>
        <h2 class="text-2xl font-bold tracking-tight">Enter your code</h2>
        <p class="mt-1.5 text-sm text-muted" x-show="!recovery">Open your authenticator app and enter the 6-digit code for {{ config('crm.security.two_factor_issuer') }}.</p>
        <p class="mt-1.5 text-sm text-muted" x-show="recovery" x-cloak>Enter one of the recovery codes you saved when you turned on two-factor. Each code works once.</p>
    </div>

    <form method="POST" action="{{ route('two-factor.verify') }}" class="flex flex-col gap-4" data-no-confirm data-quiet-success data-loading-text="Checking code…" data-error-title="Code not accepted" data-success-timer="900">
        @csrf
        <div class="flex flex-col gap-1.5" x-show="!recovery">
            <label for="code" class="text-sm font-medium">Authentication code</label>
            <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" autofocus
                   :disabled="recovery" placeholder="123 456"
                   class="h-12 rounded-lg border bg-white px-3 text-center font-mono text-xl tracking-[0.3em] focus:border-brand-600 focus:ring-0 @error('code') border-red-500 @else border-line @enderror">
            @error('code')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>

        <div class="flex flex-col gap-1.5" x-show="recovery" x-cloak>
            <label for="recovery_code" class="text-sm font-medium">Recovery code</label>
            <input id="recovery_code" name="recovery_code" type="text" autocomplete="off" autocapitalize="none" spellcheck="false"
                   :disabled="!recovery" placeholder="abcde-12345"
                   class="h-12 rounded-lg border bg-white px-3 font-mono text-base focus:border-brand-600 focus:ring-0 @error('recovery_code') border-red-500 @else border-line @enderror">
            @error('recovery_code')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>

        <button type="submit" class="min-h-12 rounded-lg bg-brand-600 text-base font-semibold text-white hover:bg-brand-700">Verify and sign in</button>
    </form>

    <button type="button" @click="recovery = !recovery; $nextTick(() => document.getElementById(recovery ? 'recovery_code' : 'code').focus())" class="self-start text-sm font-medium text-brand-700 hover:underline">
        <span x-show="!recovery">Lost your phone? Use a recovery code</span>
        <span x-show="recovery" x-cloak>Use the authenticator app instead</span>
    </button>
</div>
@endsection
