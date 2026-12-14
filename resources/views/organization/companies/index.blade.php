@extends('layouts.app')

@section('title', 'Companies')

@section('content')
    <div class="mx-auto flex max-w-5xl flex-col gap-6">
        <header>
            <h1 class="text-2xl font-bold tracking-tight">Companies</h1>
            <p class="text-muted">{{ config('group.name') }} companies you have access to.</p>
        </header>

        <section class="grid gap-4 md:grid-cols-3" aria-label="Companies">
            @foreach ($userCompanies as $company)
                <article @class([
                    'flex items-center gap-3 rounded-xl border bg-white p-4',
                    'border-brand-600 ring-1 ring-brand-600' => $company->is($activeCompany),
                    'border-line' => ! $company->is($activeCompany),
                ])>
                    <img src="{{ asset($company->logo_path) }}" alt="" class="size-14 shrink-0 rounded-lg object-contain">
                    <div class="min-w-0 leading-tight">
                        <h2 class="font-semibold">{{ $company->name }}</h2>
                        <p class="font-mono text-sm text-muted">{{ $company->code }}</p>
                        @if ($company->is($activeCompany))
                            <span class="mt-1.5 inline-block rounded-md bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">Current company</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </section>

        <section class="rounded-xl border border-line bg-white p-5" aria-label="Current company profile">
            <h2 class="mb-3 font-semibold">{{ $activeCompany->name }} profile</h2>
            @if ($canUpdate)
                <form method="POST" action="{{ route('companies.update') }}" class="grid gap-3 sm:grid-cols-2" data-confirm-title="Save company profile?" data-confirm-message="The new name shows across the app straight away." data-confirm-ok="Save">
                    @csrf @method('PUT')
                    <x-field name="name" label="Company name" required :value="$activeCompany->name" maxlength="120" />
                    <x-field name="legal_name" label="Legal entity name" :value="$activeCompany->legal_name" maxlength="190" />
                    <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save profile</button></div>
                </form>
            @else
                <dl class="grid max-w-md grid-cols-2 gap-2 text-sm">
                    <dt class="text-muted">Name</dt><dd class="text-right">{{ $activeCompany->name }}</dd>
                    <dt class="text-muted">Legal entity</dt><dd class="text-right">{{ $activeCompany->legal_name ?? '—' }}</dd>
                </dl>
            @endif
        </section>

        @if ($access['companies']->isNotEmpty())
            <section class="rounded-xl border border-line bg-white p-5" aria-label="User access by company">
                <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                    <div><h2 class="font-semibold">User access by company</h2><p class="text-sm text-muted">One person can work across several companies, with a different role in each.</p></div>
                    @can('users.update')<a href="{{ route('users.index') }}" class="flex min-h-11 items-center rounded-lg border border-line px-4 text-sm font-medium">Manage access</a>@endcan
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[32rem] text-left text-sm">
                        <thead class="text-xs text-muted"><tr class="border-b border-line"><th class="w-12 py-2 pr-3">No.</th><th class="py-2 pr-3">User</th>@foreach ($access['companies'] as $c)<th class="py-2 pr-3">{{ $c->name }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($access['rows'] as $row)
                                <tr class="border-b border-line/60 last:border-0">
                                    <td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td>
                                    <td class="py-2 pr-3"><div class="font-medium">{{ $row['user']->name }}</div><div class="text-xs text-muted">{{ $row['user']->email }}</div></td>
                                    @foreach ($access['companies'] as $c)<td class="py-2 pr-3">{{ $row['roles'][$c->id] ?? '—' }}</td>@endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection
