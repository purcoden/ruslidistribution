@php
    $prev = $extra['weekStart']->subWeek();
    $next = $extra['weekStart']->addWeek();
    $statusLabel = ['pending' => ['Menunggu persetujuan', 'bg-amber-100 text-amber-900'], 'approved' => ['Disetujui', 'bg-green-100 text-green-900'], 'rejected' => ['Ditolak', 'bg-red-100 text-red-800']];
@endphp
<section class="rounded-xl border border-line bg-white">
    <header class="flex items-center justify-between gap-3 border-b border-line p-4">
        <a href="{{ route('visits.index', ['tab' => 'plan', 'week' => \App\Modules\Visits\Support\WeeklyPlan::weekKey($prev)]) }}" class="flex min-h-11 items-center rounded-lg border border-line px-3 text-sm" aria-label="Minggu sebelumnya">←</a>
        <div class="text-center">
            <h2 class="font-semibold">Rencana minggu {{ $extra['weekStart']->isoWeek }}</h2>
            <p class="text-xs text-muted">{{ $extra['weekStart']->translatedFormat('j M') }} – {{ $extra['weekStart']->endOfWeek()->translatedFormat('j M Y') }}</p>
        </div>
        <a href="{{ route('visits.index', ['tab' => 'plan', 'week' => \App\Modules\Visits\Support\WeeklyPlan::weekKey($next)]) }}" class="flex min-h-11 items-center rounded-lg border border-line px-3 text-sm" aria-label="Minggu berikutnya">→</a>
    </header>

    @error('note')<p class="border-b border-line p-3 text-sm text-red-700">{{ $message }}</p>@enderror
    @error('decision')<p class="border-b border-line p-3 text-sm text-red-700">{{ $message }}</p>@enderror

    <div class="overflow-x-auto">
        <table class="w-full min-w-[40rem] text-left text-sm">
            <thead class="text-xs text-muted">
                <tr class="border-b border-line">
                    <th class="w-12 p-3">No.</th>
                    <th class="p-3">Sales</th>
                    @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $name)<th class="w-12 p-3 text-center">{{ $name }}</th>@endforeach
                    <th class="p-3">Status</th>
                    <th class="p-3"><span class="sr-only">Keputusan</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($extra['plans'] as $plan)
                    <tr class="border-b border-line align-top last:border-0">
                        <td class="p-3 tabular-nums text-muted">{{ $loop->iteration }}</td>
                        <td class="p-3 font-medium">{{ $plan['user']->name }}<div class="text-xs font-normal text-muted">{{ $plan['total'] }} kunjungan</div></td>
                        @foreach ($plan['days'] as $n)
                            <td class="p-3 text-center tabular-nums {{ $n ? 'font-semibold' : 'text-muted' }}">{{ $n ?: '·' }}</td>
                        @endforeach
                        <td class="p-3">
                            <span class="rounded px-2 py-0.5 text-xs font-semibold {{ $statusLabel[$plan['status']][1] }}">{{ $statusLabel[$plan['status']][0] }}</span>
                            @if ($plan['pending'] > 0)<div class="mt-1 text-xs text-muted">{{ $plan['pending'] }} menunggu</div>@endif
                        </td>
                        <td class="p-3">
                            @if ($plan['pending'] > 0)
                                <form method="POST" action="{{ route('visits.plan') }}" class="flex min-w-56 flex-col gap-2">
                                    @csrf
                                    <input type="hidden" name="user_id" value="{{ $plan['user']->id }}">
                                    <input type="hidden" name="week" value="{{ $extra['weekKey'] }}">
                                    <input name="note" placeholder="Catatan (wajib bila menolak)" maxlength="255" class="h-10 rounded-lg border border-line px-3 text-sm">
                                    <div class="flex gap-2">
                                        <button name="decision" value="reject" class="min-h-10 flex-1 rounded-lg border border-line px-3 text-sm font-medium">Tolak</button>
                                        <button name="decision" value="approve" class="min-h-10 flex-1 rounded-lg bg-brand-600 px-3 text-sm font-semibold text-white hover:bg-brand-700">Setujui semua</button>
                                    </div>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="p-10 text-center text-muted">Belum ada rencana kunjungan di minggu ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
