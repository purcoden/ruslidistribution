<?php

namespace App\Modules\Tickets\Support;

use App\Modules\Tickets\Models\Ticket;
use App\Support\Export\Report;
use Carbon\CarbonImmutable;

/** Menyusun laporan tiket IT lengkap untuk PDF dan Excel. */
final class TicketReportExport
{
    /**
     * @param  array<string, mixed>  $data  hasil TicketReport::build
     * @param  list<string>  $filterLines
     */
    public function build(array $data, CarbonImmutable $from, CarbonImmutable $to, array $filterLines = []): Report
    {
        $d = fn (?int $s) => Duration::human($s);
        $fmt = fn ($x) => $x?->setTimezone(config('app.timezone'))->format('d/m/Y H:i');
        $pct = fn ($v) => $v === null ? '—' : $v.'%';
        $t = $data['total'];

        $group = fn ($rows) => $rows->map(fn ($r) => [$r['name'], $r['tickets'], $r['resolved'], $r['tickets'] - $r['resolved'] - $r['cancelled'], $r['cancelled'], $pct($r['resolved_pct']), $d($r['avg_response']), $d($r['avg_work']), $d($r['avg_total']), $d($r['work_seconds']), $r['with_blockers'], $d($r['blocked_seconds']), $pct($r['sla_response_pct']), $pct($r['sla_resolve_pct']), $r['reopened']])->all();
        $head = fn (string $label) => [$label, 'Tiket', 'Selesai', 'Belum selesai', 'Batal', 'Selesai (%)', 'Rata-rata respons', 'Rata-rata durasi kerja', 'Rata-rata total', 'Total durasi kerja', 'Tiket terkendala', 'Waktu terkendala', 'Respons sesuai SLA', 'Selesai sesuai SLA', 'Dibuka kembali'];

        $blockers = $data['blockers']->map(fn ($b) => [$b['ticket']->number, $b['ticket']->title, $b['user'], $b['reason'], $fmt($b['at']), $d($b['seconds']), $b['ongoing'] ? 'Masih terkendala' : 'Sudah dilanjutkan'])->all();

        $visits = $data['tickets']->where('onsite', true)->map(fn (Ticket $x) => [$x->number, $x->title, $x->visitBranch?->name, $x->assignee?->name, $fmt($x->visit_at), $fmt($x->started_at), $fmt($x->arrived_at), $d($x->travelSeconds()), $fmt($x->resolved_at), $d($x->workSeconds()), $x->statusLabel()])->values()->all();

        $detail = $data['tickets']->map(fn (Ticket $x) => [
            $x->number, $x->title, $x->company?->code, $x->categoryLabel(), $x->priorityLabel(), $x->statusLabel(), $x->requester?->name, $x->branch?->name, $x->assignee?->name, $x->onsite ? 'Ya: '.$x->visitBranch?->name : 'Tidak', $x->location,
            $fmt($x->created_at), $fmt($x->started_at), $fmt($x->resolved_at), $d($x->responseSeconds()), $d($x->workSeconds()), $d($x->blockedSeconds()), $x->block_count, $d($x->totalSeconds()),
            $x->status === 'cancelled' ? '—' : ($x->responseBreached() ? 'Melewati' : 'Sesuai'), $x->status === 'cancelled' ? '—' : ($x->resolveBreached() ? 'Melewati' : 'Sesuai'), $x->reopen_count ?: '',
            $x->resolution ?? $x->cancel_reason,
        ])->all();

        return new Report('Laporan Tiket IT', ['Periode '.$from->format('d/m/Y').' s.d. '.$to->format('d/m/Y'), ...$filterLines], [
            Report::summary('Ringkasan', [
                ['Jumlah tiket', $t['tickets']], ['Selesai', $t['resolved']], ['Dikerjakan', $t['in_progress']], ['Terkendala', $t['blocked']], ['Baru (belum dikerjakan)', $t['open']], ['Dibatalkan', $t['cancelled']],
                ['Tingkat penyelesaian', $pct($t['resolved_pct'])], ['Rata-rata waktu respons (dibuat sampai mulai)', $d($t['avg_response'])],
                ['Rata-rata durasi pengerjaan (tiket selesai)', $d($t['avg_work'])], ['Rata-rata total penyelesaian (dibuat sampai selesai)', $d($t['avg_total'])],
                ['Total durasi pengerjaan', $d($t['work_seconds'])], ['Penugasan kunjungan cabang', $t['onsite']], ['Rata-rata waktu perjalanan ke cabang', $d($t['avg_travel'])], ['Respons sesuai SLA', $pct($t['sla_response_pct'])], ['Penyelesaian sesuai SLA', $pct($t['sla_resolve_pct'])], ['Tiket berjalan yang melewati SLA', $t['sla_breached_open']], ['Tiket dibuka kembali', $t['reopened']], ['Tiket yang pernah terkendala', $t['with_blockers']], ['Total waktu terkendala', $d($t['blocked_seconds'])],
            ]),
            ...($data['byCompany']->count() > 1 ? [Report::table('Per perusahaan', $head('Perusahaan'), $group($data['byCompany']), 'Per perusahaan')] : []),
            Report::table('Per staf IT', $head('Staf IT'), $group($data['byAssignee']), 'Per staf IT'),
            Report::table('Per kategori kendala', $head('Kategori'), $group($data['byCategory']), 'Per kategori'),
            Report::table('Per prioritas', $head('Prioritas'), $group($data['byPriority']), 'Per prioritas'),
            Report::table('Per cabang pemohon', $head('Cabang'), $group($data['byBranch']), 'Per cabang'),
            Report::table('Kunjungan ke cabang', ['No. tiket', 'Judul', 'Cabang tujuan', 'Staf IT', 'Jadwal', 'Berangkat', 'Tiba', 'Perjalanan', 'Selesai', 'Durasi kerja', 'Status'], $visits, 'Kunjungan cabang'),
            Report::table('Per cabang tujuan kunjungan', $head('Cabang tujuan'), $group($data['byVisitBranch']), 'Per cabang tujuan'),
            Report::table('Daftar kendala pengerjaan', ['No. tiket', 'Judul', 'Staf IT', 'Alasan kendala', 'Sejak', 'Lama terkendala', 'Keadaan'], $blockers, 'Kendala'),
            Report::table('Rincian tiket', ['No. tiket', 'Judul', 'Perusahaan', 'Kategori', 'Prioritas', 'Status', 'Pemohon', 'Cabang', 'Staf IT', 'Kunjungan cabang', 'Lokasi', 'Dibuat', 'Mulai dikerjakan', 'Selesai', 'Waktu respons', 'Durasi kerja', 'Waktu terkendala', 'Jumlah kendala', 'Total penyelesaian', 'SLA respons', 'SLA selesai', 'Dibuka kembali', 'Solusi / alasan batal'], $detail, 'Rincian'),
        ], landscape: true);
    }
}
