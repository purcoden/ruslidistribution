@php
    $today = now()->format('Y-m-d');
    $prev = $extra['month']->subMonth()->format('Y-m');
    $next = $extra['month']->addMonth()->format('Y-m');
    $days = [];
    for ($d = $extra['gridStart']; $d <= $extra['gridEnd']; $d = $d->addDay()) { $days[] = $d; }
@endphp
<section class="rounded-xl border border-line bg-white">
    <header class="flex items-center justify-between gap-3 border-b border-line p-4">
        <a href="{{ route('visits.index', ['tab' => 'calendar', 'month' => $prev]) }}" class="flex min-h-11 items-center rounded-lg border border-line px-3 text-sm" aria-label="Bulan sebelumnya">←</a>
        <h2 class="font-semibold">{{ $extra['month']->translatedFormat('F Y') }}</h2>
        <a href="{{ route('visits.index', ['tab' => 'calendar', 'month' => $next]) }}" class="flex min-h-11 items-center rounded-lg border border-line px-3 text-sm" aria-label="Bulan berikutnya">→</a>
    </header>

    {{-- Desktop: grid bulanan --}}
    <div class="hidden md:block">
        <div class="grid grid-cols-7 border-b border-line text-center text-xs font-semibold text-muted">
            @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $name)<div class="py-2">{{ $name }}</div>@endforeach
        </div>
        <div class="grid grid-cols-7">
            @foreach ($days as $day)
                @php($key = $day->format('Y-m-d'))
                @php($items = $extra['byDay']->get($key, collect()))
                <div @class(['min-h-28 border-b border-r border-line p-1.5 text-xs', 'bg-canvas text-muted' => $day->month !== $extra['month']->month])>
                    <div @class(['mb-1 flex h-6 w-6 items-center justify-center rounded-full font-semibold', 'bg-brand-600 text-white' => $key === $today])>{{ $day->day }}</div>
                    @foreach ($items->take(3) as $v)
                        <a href="{{ route('visits.show', $v) }}" @class(['mb-0.5 block truncate rounded px-1.5 py-0.5', 'bg-green-100 text-green-900' => $v->status->value === 'done', 'bg-amber-100 text-amber-900' => $v->approval->value === 'pending', 'bg-brand-50 text-brand-700' => $v->status->value !== 'done' && $v->approval->value !== 'pending'])>
                            {{ $v->scheduled_at->format('H.i') }} {{ $v->customer->name }}
                        </a>
                    @endforeach
                    @if ($items->count() > 3)<div class="px-1.5 text-muted">+{{ $items->count() - 3 }} lagi</div>@endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- Mobile: daftar per hari yang ada kunjungan --}}
    <ul class="divide-y divide-line md:hidden">
        @forelse ($extra['byDay']->filter(fn ($rows, $k) => str_starts_with($k, $extra['month']->format('Y-m'))) as $key => $items)
            <li class="p-4">
                <div class="mb-2 text-sm font-semibold">{{ \Carbon\CarbonImmutable::parse($key)->translatedFormat('l, j F') }}</div>
                @foreach ($items as $v)
                    <a href="{{ route('visits.show', $v) }}" class="flex min-h-11 items-center justify-between gap-3 text-sm">
                        <span class="truncate">{{ $v->scheduled_at->format('H.i') }} · {{ $v->customer->name }}</span>
                        <span class="shrink-0 text-xs text-muted">{{ $v->user->name }}</span>
                    </a>
                @endforeach
            </li>
        @empty
            <li class="p-10 text-center text-sm text-muted">Tidak ada kunjungan bulan ini.</li>
        @endforelse
    </ul>
</section>
