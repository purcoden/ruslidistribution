@extends('layouts.app')

@section('title', 'Account security')

@php
    $fieldError = fn (string $form) => old('_form') === $form ? $errors->first('password') : null;
    $input = 'h-11 w-full rounded-lg border border-line bg-white px-3 text-base focus:border-brand-600 focus:ring-0';
@endphp

@section('content')
<div class="mx-auto flex max-w-2xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Account security</h1>
        <p class="mt-1 text-sm text-muted">Protect your sign-in and check where your account is in use.</p>
    </header>

    {{-- Two-factor authentication --}}
    <section class="rounded-xl border border-line bg-white" aria-labelledby="tfa-title">
        <div class="flex items-start justify-between gap-4 p-5">
            <div>
                <h2 id="tfa-title" class="font-semibold">Two-factor authentication</h2>
                <p class="mt-0.5 text-sm text-muted">A code from your phone is needed as well as your password, so a stolen password alone can't open your account.</p>
            </div>
            @if ($user->hasTwoFactor())
                <span class="shrink-0 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">On</span>
            @else
                <span class="shrink-0 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">Off</span>
            @endif
        </div>

        @if ($recoveryCodes)
            <div class="mx-5 mb-5 rounded-lg border border-amber-300 bg-amber-50 p-4" x-data="{ copied: false }">
                <p class="text-sm font-semibold text-amber-900">Your recovery codes</p>
                <p class="mt-0.5 text-sm text-amber-900">Store them in a password manager or print them. They won't be shown again.</p>
                <ul class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1.5 font-mono text-[15px] text-ink" x-ref="codes">
                    @foreach ($recoveryCodes as $code)<li>{{ $code }}</li>@endforeach
                </ul>
                <button type="button" class="mt-3 min-h-11 rounded-lg border border-amber-300 bg-white px-4 text-sm font-medium"
                        @click="navigator.clipboard.writeText(@js(implode("\n", $recoveryCodes))).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                    <span x-show="!copied">Copy codes</span><span x-show="copied" x-cloak>Copied</span>
                </button>
            </div>
        @endif

        <div class="border-t border-line p-5">
            @if ($user->hasTwoFactor())
                <p class="text-sm">On since {{ $user->two_factor_confirmed_at->format('j F Y') }}. <span class="{{ $recoveryLeft <= 2 ? 'font-medium text-red-700' : 'text-muted' }}">{{ $recoveryLeft }} recovery {{ Str::plural('code', $recoveryLeft) }} left.</span></p>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <form method="POST" action="{{ route('account.security.recovery-codes') }}" class="flex flex-col gap-2" data-no-confirm data-loading-text="Creating codes…" data-error-title="Codes not created">
                        @csrf <input type="hidden" name="_form" value="codes">
                        <label for="codes-password" class="text-sm font-medium">New recovery codes</label>
                        <input id="codes-password" name="password" type="password" required autocomplete="current-password" placeholder="Your password" class="{{ $input }}">
                        @if ($e = $fieldError('codes'))<p class="text-sm text-red-600" role="alert">{{ $e }}</p>@endif
                        <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-medium hover:bg-canvas">Create new codes</button>
                    </form>
                    <form method="POST" action="{{ route('account.security.two-factor.disable') }}" class="flex flex-col gap-2" data-confirm-title="Turn off two-factor?" data-confirm-message="Your account will be protected by your password only." data-confirm-ok="Turn off" data-danger data-loading-text="Turning off…" data-error-title="Two-factor is still on">
                        @csrf @method('DELETE') <input type="hidden" name="_form" value="disable">
                        <label for="disable-password" class="text-sm font-medium">Turn off two-factor</label>
                        <input id="disable-password" name="password" type="password" required autocomplete="current-password" placeholder="Your password" class="{{ $input }}">
                        @if ($e = $fieldError('disable'))<p class="text-sm text-red-600" role="alert">{{ $e }}</p>@endif
                        <button class="min-h-11 rounded-lg border border-red-300 px-4 text-sm font-medium text-red-700 hover:bg-red-50">Turn off</button>
                    </form>
                </div>
            @elseif ($setupSecret)
                <ol class="flex flex-col gap-5">
                    <li>
                        <p class="text-sm font-medium">1. Scan this QR code with an authenticator app</p>
                        <p class="mt-0.5 text-sm text-muted">Google Authenticator, Microsoft Authenticator, 1Password or any app that supports time-based codes.</p>
                        <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center">
                            <div class="size-48 shrink-0 rounded-lg border border-line bg-white p-2 [&>svg]:size-full" role="img" aria-label="QR code for two-factor setup">{!! $qrSvg !!}</div>
                            <div class="text-sm">
                                <p class="text-muted">Can't scan it? Enter this key instead:</p>
                                <p class="mt-1 select-all break-all font-mono text-[15px] tracking-wide">{{ trim(chunk_split($setupSecret, 4, ' ')) }}</p>
                            </div>
                        </div>
                    </li>
                    <li>
                        <form method="POST" action="{{ route('account.security.two-factor.confirm') }}" class="flex flex-col gap-2" data-no-confirm data-loading-text="Checking code…" data-error-title="Code not accepted">
                            @csrf
                            <label for="setup-code" class="text-sm font-medium">2. Enter the 6-digit code from the app</label>
                            <div class="flex gap-2">
                                <input id="setup-code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" required autocomplete="one-time-code" placeholder="123 456"
                                       class="h-11 w-40 rounded-lg border bg-white px-3 text-center font-mono text-lg tracking-[0.2em] focus:border-brand-600 focus:ring-0 @error('code') border-red-500 @else border-line @enderror">
                                <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Turn on</button>
                            </div>
                            @error('code')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                        </form>
                    </li>
                </ol>
                <form method="POST" action="{{ route('account.security.two-factor.cancel') }}" class="mt-4" data-no-dialog>
                    @csrf @method('DELETE')
                    <button class="text-sm font-medium text-muted underline">Cancel setup</button>
                </form>
            @else
                <form method="POST" action="{{ route('account.security.two-factor.start') }}" class="flex flex-col gap-2 sm:max-w-sm" data-no-confirm data-quiet-success data-loading-text="Preparing…" data-error-title="Couldn't start setup">
                    @csrf <input type="hidden" name="_form" value="start">
                    <label for="start-password" class="text-sm font-medium">Confirm your password to set it up</label>
                    <input id="start-password" name="password" type="password" required autocomplete="current-password" class="{{ $input }}">
                    @if ($e = $fieldError('start'))<p class="text-sm text-red-600" role="alert">{{ $e }}</p>@endif
                    <button class="min-h-11 self-start rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Set up two-factor</button>
                </form>
            @endif
        </div>
    </section>

    {{-- Password --}}
    <section class="flex items-center justify-between gap-4 rounded-xl border border-line bg-white p-5">
        <div>
            <h2 class="font-semibold">Password</h2>
            <p class="mt-0.5 text-sm text-muted">Use at least 12 characters that you don't use anywhere else.</p>
        </div>
        <a href="{{ route('account.password.edit') }}" class="flex min-h-11 shrink-0 items-center rounded-lg border border-line px-4 text-sm font-medium hover:bg-canvas">Change</a>
    </section>

    {{-- Signed-in devices --}}
    <section class="rounded-xl border border-line bg-white" aria-labelledby="sessions-title">
        <div class="p-5">
            <h2 id="sessions-title" class="font-semibold">Where you're signed in</h2>
            <p class="mt-0.5 text-sm text-muted">Browsers active in the last {{ config('session.lifetime') }} minutes. Sign-ins end on their own after {{ config('crm.security.session_max_hours') }} hours.</p>
        </div>
        @if ($sessions === null)
            <p class="border-t border-line px-5 py-4 text-sm text-muted">Device list needs SESSION_DRIVER=database.</p>
        @else
            <ul class="divide-y divide-line border-t border-line">
                @foreach ($sessions as $s)
                    <li class="flex items-center gap-3 px-5 py-3">
                        <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">{{ $s->device }}</p>
                            <p class="text-xs text-muted">{{ $s->ip }} · {{ $s->current ? 'Active now' : $s->last_active->diffForHumans() }}</p>
                        </div>
                        @if ($s->current)<span class="shrink-0 rounded-full bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700">This device</span>@endif
                    </li>
                @endforeach
            </ul>
        @endif
        <form method="POST" action="{{ route('account.security.sessions.destroy') }}" class="flex flex-col gap-2 border-t border-line p-5 sm:flex-row sm:items-end" data-confirm-title="Sign out other devices?" data-confirm-message="Every other browser signed in to your account will be signed out." data-confirm-ok="Sign out" data-danger data-loading-text="Signing out devices…" data-error-title="Devices not signed out">
            @csrf @method('DELETE') <input type="hidden" name="_form" value="sessions">
            <div class="flex flex-1 flex-col gap-1.5">
                <label for="sessions-password" class="text-sm font-medium">Sign out everywhere else</label>
                <input id="sessions-password" name="password" type="password" required autocomplete="current-password" placeholder="Your password" class="{{ $input }}">
                @if ($e = $fieldError('sessions'))<p class="text-sm text-red-600" role="alert">{{ $e }}</p>@endif
            </div>
            <button class="min-h-11 shrink-0 rounded-lg border border-line px-4 text-sm font-medium hover:bg-canvas">Sign out other devices</button>
        </form>
    </section>
</div>
@endsection
