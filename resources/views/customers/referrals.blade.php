@extends('layouts.app')

@section('title', 'Referrals')

@section('content')
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header>
        <a href="{{ route('customers.index') }}" class="text-sm text-muted underline">← Customers</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Referrals</h1>
        <p class="text-muted">
            {{ $on ? 'Points per $1, from level 1: '.implode(' / ', $rates).'.' : 'Referrals are off for '.$company->name.'.' }}
            <a href="{{ route('settings.store') }}#referrals-title" class="font-semibold text-brand-700 hover:underline">{{ $on ? 'Change' : 'Turn on in Settings' }}</a>
        </p>
    </header>

    <dl class="grid grid-cols-2 divide-x divide-line rounded-xl border border-line bg-white text-sm">
        <div class="px-5 py-4"><dt class="text-muted">Customers who came through a referral</dt><dd class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($joined) }}</dd></div>
        <div class="px-5 py-4"><dt class="text-muted">Points given to referrers</dt><dd class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($given) }}</dd></div>
    </dl>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Referrers">
        @if ($referrers->isEmpty())
            <div class="px-6 py-14 text-center">
                <p class="font-semibold">Nobody has referred anyone yet</p>
                <p class="mt-1 text-sm text-muted">Customers find their code under My Account → Refer friends.</p>
            </div>
        @else
            <table class="w-full text-left text-sm">
                <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                    <tr>
                        <th class="px-5 py-2.5 font-semibold">Customer</th>
                        <th class="px-3 py-2.5 text-right font-semibold">Referred</th>
                        <th class="px-5 py-2.5 text-right font-semibold">Points earned</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($referrers as $profile)
                        <tr>
                            <td class="px-5 py-3"><a href="{{ route('customers.show', $profile->customer_id) }}#referrals-title" class="font-semibold hover:underline">{{ $profile->customer->name }}</a><span class="block font-mono text-xs text-muted">{{ $profile->referral_code }}</span></td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $profile->referrals_count }}</td>
                            <td class="px-5 py-3 text-right font-semibold tabular-nums">{{ number_format((int) $profile->referral_points) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($referrers->hasPages())<div class="border-t border-line px-4 py-3">{{ $referrers->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
