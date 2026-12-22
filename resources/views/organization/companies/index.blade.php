@extends('layouts.app')

@section('title', 'Companies')

@section('content')
    <div class="mx-auto flex max-w-5xl flex-col gap-6">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Companies</h1>
                <p class="text-muted">{{ config('group.name') }} companies you have access to.</p>
            </div>
            <a href="{{ route('settings.company') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">{{ $activeCompany->name }} settings</a>
        </header>

        <section class="grid gap-3 sm:grid-cols-3" aria-label="Companies">
            @foreach ($userCompanies as $company)
                <article @class([
                    'flex items-center gap-3 rounded-xl border bg-white p-4',
                    'border-brand-600 ring-1 ring-brand-600' => $company->is($activeCompany),
                    'border-line' => ! $company->is($activeCompany),
                ])>
                    <img src="{{ \App\Support\BrandAsset::url($company->logo_path) }}" alt="" class="h-16 w-12 shrink-0 object-contain">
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

        @if ($access['companies']->isNotEmpty())
            <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="access-title">
                <div class="flex flex-wrap items-start justify-between gap-2 border-b border-line px-5 py-4">
                    <div>
                        <h2 id="access-title" class="font-semibold">User access by company</h2>
                        <p class="text-sm text-muted">One person can work across several companies, with a different role in each.</p>
                    </div>
                    @can('users.update')<a href="{{ route('users.index') }}" class="flex min-h-11 items-center rounded-lg border border-line px-4 text-sm font-medium hover:bg-canvas">Manage access</a>@endcan
                </div>

                <table class="hidden w-full text-left text-sm lg:table">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-5 py-2.5 font-semibold">User</th>
                            @foreach ($access['companies'] as $c)<th class="px-5 py-2.5 font-semibold">{{ $c->name }}</th>@endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($access['rows'] as $row)
                            <tr>
                                <td class="px-5 py-3"><div class="font-medium">{{ $row['user']->name }}</div><div class="text-xs text-muted">{{ $row['user']->email }}</div></td>
                                @foreach ($access['companies'] as $c)<td class="px-5 py-3">{{ $row['roles'][$c->id] ?? '—' }}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <x-card-list id="access-cards" label="User access by company">
                    @foreach ($access['rows'] as $row)
                        <x-mobile-card :title="$row['user']->name" :subtitle="$row['user']->email">
                            <x-slot:media><x-avatar :name="$row['user']->name" /></x-slot:media>
                            <dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-[13px]">
                                @foreach ($access['companies'] as $c)
                                    @continue(! isset($row['roles'][$c->id]))
                                    <dt class="text-muted">{{ $c->name }}</dt><dd class="font-medium">{{ $row['roles'][$c->id] }}</dd>
                                @endforeach
                            </dl>
                        </x-mobile-card>
                    @endforeach
                </x-card-list>
            </section>
        @endif
    </div>
@endsection
