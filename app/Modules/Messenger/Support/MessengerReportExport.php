<?php

namespace App\Modules\Messenger\Support;

use App\Modules\Messenger\Models\MessengerTask;
use App\Support\Export\Report;
use Carbon\CarbonImmutable;

/** Menyusun isi laporan Messenger untuk PDF dan Excel. */
final class MessengerReportExport
{
    public function __construct(private readonly MessengerReport $service) {}

    /**
     * @param  array<string, mixed>  $data  hasil MessengerReport::build
     * @param  list<string>  $filterLines
     */
    public function build(array $data, CarbonImmutable $from, CarbonImmutable $to, array $filterLines = []): Report
    {
        $m = fn (?int $v) => $v === null ? '—' : ($v >= 120 ? round($v / 60, 1).' jam' : $v.' mnt');
        $t = $data['total'];
        $fmt = fn ($d) => $d?->setTimezone(config('app.timezone'))->format('d/m/Y H:i');
        $group = fn ($rows, string $label) => $rows->map(fn ($r) => [$r['name'], $r['tasks'], $r['completed'], $r['stops_done'], $r['stops_failed'], $r['on_time_pct'] === null ? '—' : $r['on_time_pct'].'%', $m($r['avg_at_location']), $m($r['avg_return'])])->all();
        $head = fn (string $label) => [$label, 'Tugas', 'Selesai', 'Tujuan selesai', 'Tujuan gagal', 'Tepat waktu', 'Rata-rata di lokasi', 'Rata-rata kembali'];

        $detail = $data['tasks']->flatMap(fn (MessengerTask $task) => $task->stops->map(fn ($s) => [
            $task->number, $task->title, $task->kindLabel(), $task->statusLabel(), $task->branch?->name, $task->assignee?->name, $fmt($task->due_at), $s->seq, $s->name,
            $s->statusLabel(), $fmt($s->arrived_at), $fmt($s->finished_at), $s->receiver_name, $s->fail_reason, $s->proof_incomplete ? 'Ya' : 'Tidak', $fmt($task->returned_at), $this->service->isLate($task) ? 'Ya' : 'Tidak',
        ]))->values()->all();

        return new Report('Laporan Messenger', ['Periode '.$from->format('d/m/Y').' s.d. '.$to->format('d/m/Y'), ...$filterLines], [
            Report::summary('Ringkasan', [
                ['Jumlah tugas', $t['tasks']], ['Tugas selesai', $t['completed']], ['Tugas dibatalkan', $t['cancelled']], ['Tugas belum selesai', $t['open']],
                ['Tujuan selesai', $t['stops_done']], ['Tujuan gagal', $t['stops_failed']], ['Tepat waktu', $t['on_time_pct'] === null ? '—' : $t['on_time_pct'].'%'],
                ['Rata-rata di lokasi', $m($t['avg_at_location'])], ['Rata-rata antar tujuan', $m($t['avg_between'])], ['Rata-rata kembali ke kantor', $m($t['avg_return'])],
                ['Respons (ditugaskan sampai berangkat)', $m($t['avg_response'])], ['Bukti belum lengkap', $t['proof_incomplete']],
            ]),
            Report::table('Per messenger', $head('Messenger'), $group($data['byMessenger'], 'Messenger'), 'Per messenger'),
            Report::table('Per jenis tugas', $head('Jenis'), $group($data['byKind'], 'Jenis'), 'Per jenis'),
            Report::table('Per cabang', $head('Cabang'), $group($data['byBranch'], 'Cabang'), 'Per cabang'),
            Report::table('Rincian tugas dan tujuan', ['No. tugas', 'Judul', 'Jenis', 'Status tugas', 'Cabang', 'Messenger', 'Tenggat', 'Urutan', 'Tujuan', 'Status tujuan', 'Tiba', 'Selesai', 'Penerima', 'Alasan gagal', 'Bukti belum lengkap', 'Kembali ke kantor', 'Terlambat'], $detail, 'Rincian'),
        ], landscape: true);
    }
}
