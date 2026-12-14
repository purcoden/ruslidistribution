@php
    $prev = $extra['month']->subMonth()->format('Y-m');
    $next = $extra['month']->addMonth()->format('Y-m');
    $fmt = fn (?int $m) => $m === null ? '—' : $m.' mnt';
    $cols = [['planned', 'Terjadwal'], ['done', 'Selesai'], ['cancelled', 'Batal'], ['flagged', 'Ada temuan'], ['rejected', 'Ditolak'], ['interested', 'Tertarik'], ['follow_up', 'Follow-up'], ['quotation', 'Minta quotation']];
@endphp
<section class="rounded-xl border border-line bg-white">
    <header class="flex items-center justify-between gap-3 border-b border-line p-4">
        <a href="{{ route('visits.index', ['tab' => 'report', 'month' => $prev]) }}" class="flex min-h-11 items-center rounded-lg border border-line px-3 text-sm" aria-label="Bulan sebelumnya">←</a>
        <h2 class="font-semibold">Laporan kunjungan {{ $extra['month']->translatedFormat('F Y') }}</h2>
        <a href="{{ route('visits.index', ['tab' => 'report', 'month' => $next]) }}" class="flex min-h-11 items-center rounded-lg border border-line px-3 text-sm" aria-label="Bulan berikutnya">→</a>
    </header>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[44rem] text-left text-sm">
            <thead class="text-xs text-muted">
                <tr class="border-b border-line"><th class="w-12 p-3">No.</th><th class="p-3">Sales</th>@foreach ($cols as [, $label])<th class="p-3 text-right">{{ $label }}</th>@endforeach<th class="p-3 text-right">Rata-rata durasi</th><th class="p-3 text-right">Kembali ke kantor</th></tr>
            </thead>
            <tbody>
                @forelse ($extra['rows'] as $row)
                    <tr class="border-b border-line last:border-0">
                        <td class="p-3 tabular-nums text-muted">{{ $loop->iteration }}</td>
                        <td class="p-3 font-medium">{{ $row['name'] }}</td>
                        @foreach ($cols as [$key])<td class="p-3 text-right tabular-nums {{ $row[$key] ? '' : 'text-muted' }}">{{ $row[$key] }}</td>@endforeach
                        <td class="p-3 text-right tabular-nums">{{ $fmt($row['avg_minutes']) }}</td>
                        <td class="p-3 text-right tabular-nums">{{ $fmt($row['avg_return']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="12" class="p-10 text-center text-muted">Belum ada kunjungan di bulan ini.</td></tr>
                @endforelse
            </tbody>
            @if ($extra['rows']->isNotEmpty())
                <tfoot><tr class="border-t border-line bg-canvas font-semibold"><td class="p-3"></td><td class="p-3">Total</td>@foreach ($cols as [$key])<td class="p-3 text-right tabular-nums">{{ $extra['total'][$key] }}</td>@endforeach<td class="p-3 text-right tabular-nums">{{ $fmt($extra['total']['avg_minutes']) }}</td><td class="p-3 text-right tabular-nums">{{ $fmt($extra['total']['avg_return']) }}</td></tr></tfoot>
            @endif
        </table>
    </div>
</section>
