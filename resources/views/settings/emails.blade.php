@extends('layouts.app')

@section('title', 'Emails')

@section('content')
@php use App\Support\Mail\EmailSettings; $v = $settings->values; @endphp
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
        <p class="text-muted">For {{ $company->name }}. Each company keeps its own settings.</p>
    </header>

    <x-section-tabs group="settings" active="settings.emails" />

    @unless ($delivers)
        <p class="rounded-xl border border-amber-300 bg-amber-50 px-5 py-4 text-sm text-amber-900">No mail server is set up yet: emails are written to the log and reach nobody. Fill in the <span class="font-mono">MAIL_</span> settings in <span class="font-mono">.env</span>.</p>
    @endunless

    <form method="POST" action="{{ route('settings.emails.update') }}" class="flex flex-col gap-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the settings">
        @csrf @method('PUT')
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="emails-title">
            <h2 id="emails-title" class="border-b border-line px-5 py-4 font-semibold">Emails</h2>
            <ul class="divide-y divide-line">
                @foreach (EmailSettings::kinds($company) as $kind => [$label, $about])
                    <li class="flex items-center gap-4 px-5 py-3.5">
                        <div class="min-w-0 flex-1">
                            <label for="on-{{ $kind }}" class="font-medium">{{ $label }}</label>
                            <p class="text-[13px] text-muted">{{ $about }}@if ($kind === 'products') {{ $subscribers }} {{ str('customer')->plural($subscribers) }} on the list.@endif
                                <a href="{{ route('settings.emails.preview', $kind) }}" target="_blank" rel="noopener" class="whitespace-nowrap font-medium text-brand-700 underline">See the email</a></p>
                        </div>
                        <input id="on-{{ $kind }}" type="checkbox" name="on[]" value="{{ $kind }}" class="switch" @checked(old('after') !== null ? in_array($kind, (array) old('on'), true) : $settings->on($kind)) @disabled(! $canUpdate)>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5" aria-labelledby="staff-title">
            <h2 id="staff-title" class="font-semibold">Stock warnings go to</h2>
            <div class="flex flex-col gap-1.5">
                <label for="staff" class="text-sm font-medium">Email addresses</label>
                <textarea id="staff" name="staff" rows="2" placeholder="you@example.com, warehouse@example.com" aria-describedby="staff-hint" @disabled(! $canUpdate)
                          class="rounded-lg border bg-white px-3 py-2.5 text-base focus:border-brand-600 focus:ring-0 {{ $errors->has('staff*') ? 'border-red-500' : 'border-line' }}">{{ implode(', ', (array) old('staff', $v['staff'])) }}</textarea>
                <p id="staff-hint" class="text-xs text-muted">Separate them with a comma. Empty: the company's administrators{{ $fallback ? ' ('.implode(', ', $fallback).')' : '' }}. Set the limits under <a href="{{ route('stock.limits') }}" class="underline">Stock → Min & max</a>.</p>
                @error('staff.*')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5" aria-labelledby="remind-title">
            <div>
                <h2 id="remind-title" class="font-semibold">Payment reminders</h2>
                <p class="text-sm text-muted">Sent in the morning. A customer with several invoices gets one email.</p>
            </div>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <x-field name="before" label="Days before due" type="number" min="1" max="60" inputmode="numeric" :value="$v['before']" placeholder="None" />
                <x-field name="after" label="Days after due" type="number" min="1" max="90" inputmode="numeric" required :value="$v['after']" />
                <x-field name="every" label="Repeat after (days)" type="number" min="1" max="90" inputmode="numeric" required :value="$v['every']" />
                <x-field name="most" label="Stop after" type="number" min="1" max="20" inputmode="numeric" required :value="$v['most']" hint="Overdue reminders per invoice." />
            </div>
        </section>
        @if ($canUpdate)<div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save emails</button></div>@endif
    </form>

    @if ($canUpdate)
        <form method="POST" action="{{ route('settings.emails.test') }}" class="grid items-start gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-[12rem_1fr_auto]" data-no-confirm data-loading-text="Sending…" data-error-title="Could not send it">
            @csrf
            <h2 class="font-semibold sm:col-span-3">Send yourself an example</h2>
            <x-select name="kind" label="Email" required :options="array_map(fn ($k) => $k[0], EmailSettings::kinds($company))" />
            <x-field name="to" label="To" type="email" required :value="auth()->user()->email" />
            <button class="min-h-11 rounded-lg border border-line px-5 text-sm font-semibold hover:bg-canvas sm:mt-[1.65rem]">Send</button>
        </form>
    @endif
</div>
@endsection
