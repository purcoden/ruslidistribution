<?php

namespace Tests\Feature\Messenger;

use App\Modules\Messenger\Models\MessengerStop;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Messenger\Support\MessengerReport;
use Carbon\CarbonImmutable;
use Tests\Concerns\ReadsXlsx;

class ReportTest extends MessengerTestCase
{
    use ReadsXlsx;

    /** Tugas selesai dengan jam yang bisa diatur: berangkat 09:00, tiba 09:30, selesai 09:50, kembali 10:20. */
    private function finished($messenger, string $due, array $stopTimes = [], string $title = 'Tugas'): MessengerTask
    {
        $task = $this->assigned($messenger, ['title' => $title, 'stops' => [['name' => 'A'], ['name' => 'B']]]);
        $d = CarbonImmutable::now()->setTime(9, 0);
        $this->inCompany('BGT', function () use ($task, $d, $due): void {
            $task->forceFill(['assigned_at' => $d, 'started_at' => $d->addMinutes(30), 'returned_at' => $d->addMinutes(140), 'completed_at' => $d->addMinutes(140), 'status' => 'completed', 'due_at' => $d->setTimeFromTimeString($due)])->save();
            $times = [[30, 50], [80, 110]];

            foreach (MessengerStop::query()->where('task_id', $task->id)->orderBy('seq')->get() as $i => $stop) {
                $stop->forceFill(['status' => 'done', 'arrived_at' => $d->addMinutes($times[$i][0]), 'finished_at' => $d->addMinutes($times[$i][1])])->save();
            }
        });

        return $task;
    }

    public function test_metrics_cover_on_time_durations_and_failures(): void
    {
        $a = $this->messenger();
        $b = $this->messenger();
        $this->finished($a, '12:00');                                        // tepat waktu (selesai 10:50)
        $this->finished($a, '10:00');                                        // terlambat
        $open = $this->assigned($b, ['title' => 'Masih berjalan']);
        $failed = $this->assigned($b, ['title' => 'Gagal', 'stops' => [['name' => 'Tutup']]]);
        $this->inCompany('BGT', fn () => MessengerStop::query()->where('task_id', $failed->id)->update(['status' => 'failed', 'fail_reason' => 'Kantor tutup', 'finished_at' => now()]));
        $this->assertNotNull($open);

        $data = $this->inCompany('BGT', fn () => app(MessengerReport::class)->build(MessengerTask::query(), now()->startOfMonth()->toImmutable(), now()->toImmutable()));
        $row = $data['byMessenger']->firstWhere('name', $a->name);

        $this->assertSame(2, $row['tasks']);
        $this->assertSame(2, $row['completed']);
        $this->assertSame(4, $row['stops_done']);
        $this->assertSame(50, $row['on_time_pct']);
        $this->assertSame(25, $row['avg_at_location']);                      // (20 + 30) / 2
        $this->assertSame(30, $row['avg_between']);                          // selesai 09:50 → tiba 10:20
        $this->assertSame(30, $row['avg_return']);                           // selesai 10:50 → kembali 11:20
        $this->assertSame(30, $row['avg_response']);
        $this->assertSame(1, $data['total']['stops_failed']);
        $this->assertSame(1, $data['failed']->count());
        $this->assertSame('Kantor tutup', $data['failed'][0]['stop']->fail_reason);
        $this->assertGreaterThanOrEqual(1, $data['late']->count());
        $this->assertSame(4, $data['byKind']->first()['tasks']);
    }

    public function test_report_page_filters_and_exports_follow_access(): void
    {
        $messenger = $this->messenger();
        $this->finished($messenger, '12:00', [], 'Tugas Laporan');
        $manager = $this->manager();

        $this->actingAs($manager)->get(route('messenger.report'))->assertOk()->assertSee('Laporan Messenger')->assertSee($messenger->name)->assertSee('Tepat waktu')->assertSee('Rata-rata kembali ke kantor');
        $this->get(route('messenger.report', ['assignee' => $messenger->id + 999]))->assertOk()->assertDontSee($messenger->name.'</td>', false);
        $this->get(route('messenger.report', ['from' => '2026-12-31', 'to' => '2026-01-01']))->assertSessionHasErrors('to');
        $this->get(route('messenger.report', ['kind' => 'ngawur']))->assertSessionHasErrors('kind');

        $xlsx = $this->get(route('messenger.report.export'));
        $this->assertXlsxDownload($xlsx);
        $text = $this->xlsxText($xlsx);
        $this->assertStringContainsString('LAPORAN MESSENGER', $text);
        $this->assertStringContainsString('Tugas Laporan', $text);
        $this->assertStringContainsString($messenger->name, $text);
        $this->assertCount(2, array_filter($this->xlsxTable($xlsx, 'No. tugas', 4), fn ($r) => str_starts_with((string) $r[0], 'MSG/')));   // 2 tujuan
        $zip = new \ZipArchive;
        $zip->open($xlsx->baseResponse->getFile()->getPathname());
        $this->assertFalse($zip->locateName('xl/media/image1.png'));   // Excel tanpa logo
        $zip->close();

        $pdf = $this->get(route('messenger.report.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Hanya yang boleh ekspor dan bukan level Own.
        $this->actingAs($this->sales())->get(route('messenger.report'))->assertForbidden();
        $this->actingAs($messenger)->get(route('messenger.report.export'))->assertForbidden();
        $this->get(route('messenger.report.pdf'))->assertForbidden();
        $this->actingAs($this->manager('BNX'))->get(route('messenger.report'))->assertOk()->assertDontSee('Tugas Laporan');
    }
}
