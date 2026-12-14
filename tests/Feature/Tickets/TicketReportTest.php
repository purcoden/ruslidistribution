<?php

namespace Tests\Feature\Tickets;

use App\Models\User;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Support\TicketReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

class TicketReportTest extends TicketTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Dua tiket selesai (satu pernah terkendala) dan satu masih baru. */
    private function seedTickets(): array
    {
        Carbon::setTestNow('2026-11-16 09:00:00');
        $employee = $this->employee();
        $it = $this->it();
        $a = $this->createTicket($employee, ['title' => 'Wifi lantai 3 putus', 'category' => 'network']);
        $b = $this->createTicket($employee, ['title' => 'Printer macet', 'category' => 'printer', 'priority' => 'low']);
        $this->createTicket($employee, ['title' => 'Belum disentuh', 'category' => 'email']);

        $this->actingAs($it);
        Carbon::setTestNow('2026-11-16 09:20:00');
        $this->post(route('tickets.start', $a));
        Carbon::setTestNow('2026-11-16 09:50:00');
        $this->post(route('tickets.resolve', $a), ['resolution' => 'Restart access point']);

        Carbon::setTestNow('2026-11-16 10:00:00');
        $this->post(route('tickets.start', $b));
        Carbon::setTestNow('2026-11-16 10:30:00');
        $this->post(route('tickets.block', $b), ['reason' => 'Menunggu toner dari vendor']);
        Carbon::setTestNow('2026-11-16 12:30:00');
        $this->post(route('tickets.start', $b));
        Carbon::setTestNow('2026-11-16 12:45:00');
        $this->post(route('tickets.resolve', $b), ['resolution' => 'Ganti toner']);

        return [$employee, $it];
    }

    public function test_report_numbers_per_staff_category_and_blockers(): void
    {
        [, $it] = $this->seedTickets();
        $data = $this->inCompany('BGT', fn () => app(TicketReport::class)->build(Ticket::query(), CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30')));
        $t = $data['total'];

        $this->assertSame(3, $t['tickets']);
        $this->assertSame(2, $t['resolved']);
        $this->assertSame(1, $t['open']);
        $this->assertSame(67, $t['resolved_pct']);
        $this->assertSame((int) round((1200 + 3600) / 2), $t['avg_response']);          // 20 menit & 60 menit
        $this->assertSame((int) round((30 * 60 + 45 * 60) / 2), $t['avg_work']);        // 30 mnt & 45 mnt
        $this->assertSame(7200, $t['blocked_seconds']);                                  // 10:30 -> 12:30
        $this->assertSame(1, $t['with_blockers']);
        $this->assertSame($it->name, $data['byAssignee']->first()['name']);
        $this->assertSame(3, $data['byCategory']->count());
        $this->assertCount(1, $data['blockers']);
        $this->assertSame('Menunggu toner dari vendor', $data['blockers'][0]['reason']);
        $this->assertSame(7200, $data['blockers'][0]['seconds']);
        $this->assertFalse($data['blockers'][0]['ongoing']);
    }

    public function test_hrd_ga_and_leader_can_pull_the_report_while_it_staff_and_employees_cannot(): void
    {
        [$employee, $it] = $this->seedTickets();

        foreach (['custom_hrd', 'custom_ga', 'custom_it_leader'] as $role) {
            $user = $this->staff($role);
            $this->actingAs($user)->get(route('tickets.report', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSee('Laporan Tiket IT')->assertSee('Wifi lantai 3 putus')->assertSee('Menunggu toner dari vendor')->assertSee('Unduh PDF')->assertSee('Unduh Excel');
        }

        foreach ([$employee, $it] as $user) {
            $this->actingAs($user)->get(route('tickets.report'))->assertForbidden();
            $this->get(route('tickets.report.export'))->assertForbidden();
            $this->get(route('tickets.report.pdf'))->assertForbidden();
        }

        $hrd = $this->staff('custom_hrd');
        $this->actingAs($hrd)->get(route('tickets.report', ['from' => '2026-12-31', 'to' => '2026-01-01']))->assertSessionHasErrors('to');
        $this->get(route('tickets.report', ['category' => 'ngawur']))->assertSessionHasErrors('category');
        // HRD melihat seluruh tiket tanpa harus membuat tiket sendiri.
        $this->get(route('tickets.index', ['tab' => 'all']))->assertOk()->assertSee('Wifi lantai 3 putus');
    }

    public function test_excel_has_letterhead_without_logo_and_pdf_has_letterhead_with_logo(): void
    {
        $this->seedTickets();
        Carbon::setTestNow('2026-11-20 08:00:00');
        $ga = $this->staff('custom_ga');
        $query = ['from' => '2026-11-01', 'to' => '2026-11-30'];

        $xlsx = $this->actingAs($ga)->get(route('tickets.report.export', $query));
        $this->assertXlsxDownload($xlsx);
        $xlsx->assertHeader('content-disposition');
        $this->assertStringContainsString('laporan-tiket-it-bgt-20261101-20261130.xlsx', $xlsx->headers->get('content-disposition'));

        $sheets = $this->xlsxSheets($xlsx);
        $this->assertSame(['Ringkasan', 'Per staf IT', 'Per kategori', 'Per prioritas', 'Per cabang', 'Kunjungan cabang', 'Per cabang tujuan', 'Kendala', 'Rincian'], array_keys($sheets));
        $company = $this->company('BGT');
        $kop = array_column($sheets['Ringkasan'], 0);
        $this->assertSame($company->legal_name ?: $company->name, $kop[0]);
        $this->assertSame('Bina Group', $kop[1]);
        $this->assertSame('LAPORAN TIKET IT', $kop[2]);
        $this->assertStringContainsString('Periode 01/11/2026 s.d. 30/11/2026', implode('|', $kop));
        $this->assertStringContainsString('Dicetak oleh '.$ga->name, implode('|', $kop));
        $detail = array_values(array_filter($sheets['Rincian'], fn ($r) => str_starts_with((string) $r[0], 'TKT/')));
        $this->assertCount(3, $detail);
        $this->assertStringContainsString('Menunggu toner', implode('|', array_merge(...$sheets['Kendala'])));

        $zip = new \ZipArchive;
        $zip->open($xlsx->baseResponse->getFile()->getPathname());
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        $this->assertEmpty(array_filter($names, fn ($n) => str_contains($n, 'xl/media/')), 'Excel tidak boleh memuat logo.');

        $pdf = $this->get(route('tickets.report.pdf', $query))->assertOk()->assertHeader('content-type', 'application/pdf');
        $body = $pdf->getContent();
        $this->assertStringStartsWith('%PDF', $body);
        $this->assertStringContainsString('/Subtype /Image', $body, 'PDF harus memuat logo.');
    }

    public function test_every_company_letterhead_uses_its_own_name_and_a_logo_exists_on_disk(): void
    {
        foreach (['BGT', 'BNX', 'TTL'] as $code) {
            $company = $this->company($code);
            $this->assertNotNull($company->logo_path);
            $this->assertFileExists(public_path($company->logo_path), $code);
        }
    }

    public function test_default_roles_can_file_tickets_and_only_it_roles_can_work_them(): void
    {
        foreach (['admin_group', 'direksi', 'manager', 'supervisor', 'sales'] as $role) {
            $this->assertStringContainsString('v', config('rbac.roles.'.$role.'.tickets'), $role);
        }

        foreach (['admin_group', 'manager', 'supervisor', 'sales'] as $role) {
            $this->assertStringContainsString('c', config('rbac.roles.'.$role.'.tickets'), $role);
        }

        $this->assertStringNotContainsString('u', config('rbac.roles.admin_group.tickets'));   // admin menugaskan, bukan teknisi

        $user = fn (string $role): User => $this->staff($role);

        foreach (['custom_messenger', 'custom_leader_messenger', 'custom_akunting', 'custom_finance', 'custom_hrd', 'custom_ga', 'custom_it_staff', 'custom_it_leader'] as $role) {
            $u = $user($role);
            $this->assertTrue($this->inCompany('BGT', fn () => $u->can('tickets.create')), $role.' bisa membuat tiket');
        }

        $this->assertTrue($this->inCompany('BGT', fn () => $user('custom_it_staff')->can('tickets.update')));
        $this->assertFalse($this->inCompany('BGT', fn () => $user('custom_hrd')->can('tickets.update')));
        $this->assertFalse($this->inCompany('BGT', fn () => $user('custom_ga')->can('tickets.update')));
        $this->assertTrue($this->inCompany('BGT', fn () => $user('custom_hrd')->can('tickets.export')));
        $this->assertSame(2, $this->inCompany('BGT', fn () => Role::query()->where('company_id', $this->company('BGT')->id)->whereIn('name', ['custom_it_staff', 'custom_it_leader'])->count()));
    }

    public function test_consolidated_report_covers_every_company_with_a_group_letterhead(): void
    {
        Carbon::setTestNow('2026-11-17 08:00:00');
        $it = $this->staff('custom_it_staff', 'BNX');
        $leader = $this->staff('custom_it_leader', 'BNX');
        $this->createTicket($this->employee('BGT'), ['title' => 'Tiket konsolidasi BGT']);
        $this->createTicket($this->employee('BNX'), ['title' => 'Tiket konsolidasi BNX'], 'BNX');
        $this->createTicket($this->employee('TTL'), ['title' => 'Tiket konsolidasi TTL'], 'TTL');
        $query = ['company' => 'all', 'from' => '2026-11-01', 'to' => '2026-11-30'];

        $this->actingAs($leader)->get(route('tickets.report', $query))->assertOk()
            ->assertSee('Semua perusahaan (Bina Group)')->assertSee('Per perusahaan')
            ->assertSee('Tiket konsolidasi BGT')->assertSee('Tiket konsolidasi BNX')->assertSee('Tiket konsolidasi TTL')
            ->assertViewHas('report', fn ($r) => $r['total']['tickets'] === 3 && $r['byCompany']->count() === 3);

        // Satu perusahaan tetap hanya miliknya.
        $this->get(route('tickets.report', ['company' => $this->company('TTL')->id] + $query))->assertOk()->assertSee('Tiket konsolidasi TTL')->assertDontSee('Tiket konsolidasi BGT');

        // Excel: kop Bina Group, ada lembar Per perusahaan, tanpa logo. PDF: kop dengan logo (banyak gambar).
        $xlsx = $this->get(route('tickets.report.export', $query));
        $this->assertXlsxDownload($xlsx);
        $this->assertStringContainsString('laporan-tiket-it-semua-perusahaan-20261101-20261130.xlsx', $xlsx->headers->get('content-disposition'));
        $sheets = $this->xlsxSheets($xlsx);
        $this->assertContains('Per perusahaan', array_keys($sheets));
        $kop = array_column($sheets['Ringkasan'], 0);
        $this->assertSame('Bina Group', $kop[0]);
        $this->assertStringContainsString('Perusahaan: semua (BGT, BNX, TTL)', implode('|', $kop));
        $this->assertCount(3, array_filter($sheets['Rincian'], fn ($r) => str_starts_with((string) $r[0], 'TKT/')));
        $this->assertEqualsCanonicalizing(['BGT', 'BNX', 'TTL'], array_map(fn ($r) => $r[2], array_values(array_filter($sheets['Rincian'], fn ($r) => str_starts_with((string) $r[0], 'TKT/')))));

        $pdf = $this->get(route('tickets.report.pdf', $query))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertGreaterThanOrEqual(3, substr_count($pdf->getContent(), '/Subtype /Image'), 'Kop grup memuat logo semua perusahaan.');

        // Pengguna satu perusahaan tidak mendapat opsi gabungan: "all" jatuh ke perusahaannya sendiri.
        $this->actingAs($this->staff('custom_hrd', 'BGT'))->get(route('tickets.report', $query))->assertOk()->assertDontSee('Semua perusahaan (Bina Group)')->assertSee('Tiket konsolidasi BGT')->assertDontSee('Tiket konsolidasi BNX');
    }

    public function test_report_measures_sla_compliance_and_reopened_tickets(): void
    {
        Carbon::setTestNow('2026-11-17 09:00:00');
        $employee = $this->employee();
        $it = $this->it();
        $a = $this->createTicket($employee, ['priority' => 'urgent', 'title' => 'A tepat waktu']);
        $b = $this->createTicket($employee, ['priority' => 'urgent', 'title' => 'B terlambat']);

        $this->actingAs($it)->post(route('tickets.start', $a));
        Carbon::setTestNow('2026-11-17 09:20:00');
        $this->post(route('tickets.resolve', $a), ['resolution' => 'OK']);
        Carbon::setTestNow('2026-11-17 11:00:00');
        $this->post(route('tickets.start', $b));                       // respons 2 jam > 30 menit
        Carbon::setTestNow('2026-11-17 11:30:00');
        $this->post(route('tickets.resolve', $b), ['resolution' => 'OK']);
        $this->actingAs($employee)->post(route('tickets.reopen', $a), ['reason' => 'muncul lagi']);

        $t = $this->inCompany('BGT', fn () => app(TicketReport::class)->build(Ticket::query(), CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30')))['total'];
        $this->assertSame(50, $t['sla_response_pct']);    // A sesuai, B melewati
        $this->assertSame(1, $t['reopened']);
        $this->assertSame(0, $t['sla_breached_open']);    // A dibuka kembali tetapi batas selesai urgent (13.00) belum lewat

        $hrd = $this->staff('custom_hrd');
        $this->actingAs($hrd)->get(route('tickets.report', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSee('Respons sesuai SLA')->assertSee('50%');
        $sheets = $this->xlsxSheets($this->get(route('tickets.report.export', ['from' => '2026-11-01', 'to' => '2026-11-30'])));
        $this->assertStringContainsString('Respons sesuai SLA', implode('|', array_column($sheets['Ringkasan'], 0)));
        $row = collect($sheets['Rincian'])->first(fn ($r) => ($r[1] ?? null) === 'B terlambat');
        $this->assertContains('Melewati', $row);
    }
}
