<?php

namespace Tests\Feature\Tickets;

use App\Modules\Tickets\Models\Ticket;
use Illuminate\Support\Carbon;

class BranchVisitTest extends TicketTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function visitPayload(array $override = []): array
    {
        $sby = $this->branchOf('BGT', 'SBY');

        return $this->payload($override + ['title' => 'Perbaiki jaringan kantor Surabaya', 'category' => 'network', 'onsite' => '1', 'visit_branch_id' => $sby->id, 'visit_date' => '2026-11-17', 'visit_time' => '09:30']);
    }

    public function test_leader_assigns_a_branch_visit_and_it_staff_sees_it_in_the_phone_list(): void
    {
        $leader = $this->staff('custom_it_leader');
        $it = $this->it();

        $this->actingAs($leader)->get(route('tickets.create'))->assertOk()->assertSee('Penugasan kunjungan ke cabang')->assertSee('Tugaskan ke staf IT');
        $this->post(route('tickets.store'), $this->visitPayload(['visit_branch_id' => '']))->assertSessionHasErrors('visit_branch_id');
        $this->post(route('tickets.store'), $this->visitPayload(['assignee_id' => $it->id]))->assertSessionHasNoErrors();

        $ticket = $this->inCompany('BGT', fn () => Ticket::query()->with('visitBranch')->latest('id')->firstOrFail());
        $this->assertTrue($ticket->onsite);
        $this->assertSame('Surabaya', $ticket->visitBranch->name);
        $this->assertSame('2026-11-17 09:30', $ticket->visit_at->format('Y-m-d H:i'));
        $this->assertSame($it->id, $ticket->assignee_id);
        $this->assertSame(1, $it->notifications()->get()->where('data.type', 'ticket_assigned')->count());

        $this->actingAs($it)->get(route('tickets.my'))->assertOk()->assertSee('Perbaiki jaringan kantor Surabaya')->assertSee('Kunjungan cabang')->assertSee('Surabaya');
        $this->get(route('tickets.work', $ticket))->assertOk()->assertSee('Berangkat')->assertSee('Surabaya');
        $this->get(route('tickets.index', ['tab' => 'new']))->assertOk()->assertSee('Kunjungan Surabaya');
    }

    public function test_ordinary_employees_cannot_create_branch_visits_and_assignments(): void
    {
        $employee = $this->employee();
        $it = $this->it();

        $this->actingAs($employee)->get(route('tickets.create'))->assertOk()->assertDontSee('Penugasan kunjungan ke cabang')->assertDontSee('Tugaskan ke staf IT');
        $this->post(route('tickets.store'), $this->visitPayload(['assignee_id' => $it->id]))->assertSessionHasErrors('assignee_id');

        $this->post(route('tickets.store'), $this->visitPayload());
        $ticket = $this->inCompany('BGT', fn () => Ticket::query()->latest('id')->firstOrFail());
        $this->assertFalse($ticket->onsite);   // permintaan onsite dari karyawan biasa diabaikan
        $this->assertNull($ticket->visit_branch_id);
    }

    public function test_travel_time_arrival_with_gps_and_idempotent_offline_resend(): void
    {
        Carbon::setTestNow('2026-11-17 08:00:00');
        $leader = $this->staff('custom_it_leader');
        $it = $this->it();
        $other = $this->it();
        $this->actingAs($leader)->post(route('tickets.store'), $this->visitPayload(['assignee_id' => $it->id]));
        $ticket = $this->inCompany('BGT', fn () => Ticket::query()->latest('id')->firstOrFail());
        $gps = ['uuid' => 'abcdef0123456789abcdef', 'lat' => -7.25, 'lng' => 112.75, 'accuracy_m' => 14];

        // Belum berangkat -> belum bisa tiba. Staf lain tidak bisa mencatat.
        $this->actingAs($it)->postJson(route('tickets.arrive', $ticket), $gps)->assertStatus(422);
        $this->actingAs($other)->postJson(route('tickets.arrive', $ticket), $gps)->assertForbidden();

        $this->actingAs($it)->post(route('tickets.work.start', $ticket->id))->assertRedirect(route('tickets.work', $ticket->id));
        $this->postJson(route('tickets.arrive', $ticket), ['uuid' => 'abcdef0123456789abcdef'])->assertStatus(422)->assertJsonPath('message', 'Lokasi belum terbaca. Aktifkan GPS lalu coba lagi.');

        Carbon::setTestNow('2026-11-17 09:15:00');
        $this->postJson(route('tickets.arrive', $ticket), $gps)->assertOk()->assertJsonPath('message', 'Tiba di Surabaya tercatat.');
        $t = $this->fresh($ticket);
        $this->assertSame(4500, $t->travelSeconds());   // 08:00 -> 09:15
        $this->assertEquals(-7.25, $t->arrived_lat);
        $this->assertSame(14, $t->arrived_accuracy_m);
        $this->assertSame(['created', 'assigned', 'started', 'arrived'], $t->events->pluck('type')->all());

        // Kirim ulang dari antrean offline: tidak menggandakan dan tidak mengubah waktu.
        Carbon::setTestNow('2026-11-17 11:00:00');
        $this->postJson(route('tickets.arrive', $ticket), $gps + ['offline' => 1, 'occurred_at' => '2026-11-17 09:15:00'])->assertOk();
        $this->assertCount(4, $this->fresh($ticket)->events);
        $this->assertSame(4500, $this->fresh($ticket)->travelSeconds());

        // Kerja di cabang lalu selesai: durasi kerja mencakup perjalanan.
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->post(route('tickets.work.resolve', $ticket->id), ['resolution' => 'Ganti switch'])->assertRedirect(route('tickets.work', $ticket->id));
        $this->assertSame(7200, $this->fresh($ticket)->work_seconds);
        $this->get(route('tickets.work', $ticket))->assertOk()->assertSee('perjalanan 1 j 15 m')->assertSee('Ganti switch');
    }

    public function test_arrival_from_a_phone_queued_offline_keeps_the_device_time(): void
    {
        Carbon::setTestNow('2026-11-17 08:00:00');
        $it = $this->it();
        $this->actingAs($this->staff('custom_it_leader'))->post(route('tickets.store'), $this->visitPayload(['assignee_id' => $it->id]));
        $ticket = $this->inCompany('BGT', fn () => Ticket::query()->latest('id')->firstOrFail());
        $this->actingAs($it)->post(route('tickets.start', $ticket));

        Carbon::setTestNow('2026-11-17 12:00:00');
        $this->postJson(route('tickets.arrive', $ticket), ['uuid' => 'abcdef0123456789abcdef', 'lat' => -7.2, 'lng' => 112.7, 'offline' => 1, 'occurred_at' => '2026-11-17 08:45:00'])->assertOk();
        $this->assertSame('2026-11-17 08:45:00', $this->fresh($ticket)->arrived_at->format('Y-m-d H:i:s'));
    }

    public function test_device_utc_timestamps_are_stored_in_the_app_timezone(): void
    {
        Carbon::setTestNow('2026-11-17 08:00:00');   // Asia/Jakarta
        $it = $this->it();
        $this->actingAs($this->staff('custom_it_leader'))->post(route('tickets.store'), $this->visitPayload(['assignee_id' => $it->id]));
        $ticket = $this->inCompany('BGT', fn () => Ticket::query()->latest('id')->firstOrFail());
        $this->actingAs($it)->post(route('tickets.start', $ticket));

        Carbon::setTestNow('2026-11-17 09:00:00');
        $this->postJson(route('tickets.arrive', $ticket), ['uuid' => 'abcdef0123456789abcdef', 'lat' => -7.2, 'lng' => 112.7, 'offline' => 1, 'occurred_at' => '2026-11-17T01:30:00.000Z'])->assertOk();   // 08:30 WIB

        $t = $this->fresh($ticket);
        $this->assertSame('2026-11-17 08:30:00', $t->arrived_at->format('Y-m-d H:i:s'));
        $this->assertSame(1800, $t->travelSeconds());
    }

    public function test_ticket_without_a_visit_has_no_arrival_and_the_report_counts_visits(): void
    {
        Carbon::setTestNow('2026-11-17 08:00:00');
        $it = $this->it();
        $leader = $this->staff('custom_it_leader');
        $this->actingAs($leader)->post(route('tickets.store'), $this->visitPayload(['assignee_id' => $it->id]));
        $visit = $this->inCompany('BGT', fn () => Ticket::query()->latest('id')->firstOrFail());
        $plain = $this->createTicket($this->employee(), ['title' => 'Biasa']);

        $this->actingAs($it)->post(route('tickets.start', $visit));
        Carbon::setTestNow('2026-11-17 09:00:00');
        $this->postJson(route('tickets.arrive', $visit), ['uuid' => 'abcdef0123456789abcdef', 'lat' => -7.2, 'lng' => 112.7])->assertOk();
        $this->post(route('tickets.start', $plain));
        $this->postJson(route('tickets.arrive', $plain), ['uuid' => 'abcdef0123456789abcdef', 'lat' => -7.2, 'lng' => 112.7])->assertStatus(422)->assertJsonPath('message', 'Tiket ini bukan kunjungan ke cabang.');

        $hrd = $this->staff('custom_hrd');
        $this->actingAs($hrd)->get(route('tickets.report', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSee('Kunjungan ke cabang')->assertSee('Surabaya')->assertSee('Kunjungan cabang');
        $xlsx = $this->get(route('tickets.report.export', ['from' => '2026-11-01', 'to' => '2026-11-30']));
        $sheets = $this->xlsxSheets($xlsx);
        $row = collect($sheets['Kunjungan cabang'])->first(fn ($r) => str_starts_with((string) $r[0], 'TKT/'));
        $this->assertSame('Surabaya', $row[2]);
        $this->assertSame('1 j', $row[7]);   // perjalanan 08:00 -> 09:00
        $this->assertCount(1, array_filter($sheets['Kunjungan cabang'], fn ($r) => str_starts_with((string) $r[0], 'TKT/')));
    }

    public function test_it_staff_lands_on_the_phone_list_and_the_service_worker_caches_it_pages(): void
    {
        $it = $this->it();
        $this->actingAs($it)->get(route('dashboard'))->assertRedirect(route('tickets.my'));
        $this->get(route('tickets.my'))->assertOk()->assertSee('Tugas IT saya')->assertSee('Semua tiket');

        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString('tickets\\/(my|work\\/\\d+)', $sw);
    }

    public function test_it_staff_serving_several_companies_works_tickets_of_any_company_without_switching(): void
    {
        Carbon::setTestNow('2026-11-17 08:00:00');
        $it = $this->staff('custom_it_staff');                       // aktif di BGT
        $this->company('BNX')->addMember($it, 'custom_it_staff', $this->branchOf('BNX', 'JKT'));
        $bnxEmployee = $this->employee('BNX');
        $bnxLeader = $this->staff('custom_it_leader', 'BNX');
        $stranger = $this->employee('TTL');

        $this->actingAs($bnxLeader)->post(route('tickets.store'), $this->payload(['title' => 'Tiket milik BNX', 'assignee_id' => $it->id, 'onsite' => '1', 'visit_branch_id' => $this->branchOf('BNX', 'SBY')->id]))->assertSessionHasNoErrors();
        $assigned = $this->inCompany('BNX', fn () => Ticket::query()->latest('id')->firstOrFail());
        $this->actingAs($bnxEmployee)->post(route('tickets.store'), $this->payload(['title' => 'Tiket baru BNX belum diambil']));
        $free = $this->inCompany('BNX', fn () => Ticket::query()->latest('id')->firstOrFail());

        // Daftar HP memuat tiket kedua perusahaan, lengkap dengan nama perusahaannya.
        $this->actingAs($it)->get(route('tickets.my'))->assertOk()->assertSee('Tiket milik BNX')->assertSee('Tiket baru BNX belum diambil')->assertSee($this->company('BNX')->name);
        $this->get(route('tickets.work', $assigned->id))->assertOk()->assertSee('Tiket milik BNX')->assertSee($this->company('BNX')->name);

        // Aksi berjalan di perusahaan tiket tanpa ganti perusahaan: berangkat, tiba, mengambil tiket bebas, kendala, selesai.
        $this->post(route('tickets.work.start', $assigned->id))->assertRedirect(route('tickets.work', $assigned->id));
        $this->postJson(route('tickets.arrive', $assigned->id), ['uuid' => 'abcdef0123456789abcdef', 'lat' => -7.2, 'lng' => 112.7])->assertOk();
        $this->post(route('tickets.work.start', $free->id))->assertSessionHasNoErrors();
        $this->post(route('tickets.work.block', $free->id), ['reason' => 'Menunggu user'])->assertSessionHasNoErrors();
        $this->post(route('tickets.work.start', $free->id))->assertSessionHasNoErrors();
        $this->post(route('tickets.work.resolve', $free->id), ['resolution' => 'Selesai'])->assertSessionHasNoErrors();

        $this->assertSame(['in_progress', $it->id, 'resolved'], [$this->fresh($assigned, 'BNX')->status, $this->fresh($assigned, 'BNX')->assignee_id, $this->fresh($free, 'BNX')->status]);
        $this->assertNotNull($this->fresh($assigned, 'BNX')->arrived_at);
        $this->assertSame(1, $bnxEmployee->notifications()->get()->where('data.type', 'ticket_progress')->count() > 0 ? 1 : 0);

        // Karyawan biasa perusahaan lain tidak menemukan tiket ini; staf IT lain boleh melihat tapi tidak mengerjakan.
        $this->actingAs($stranger)->get(route('tickets.work', $assigned->id))->assertNotFound();
        $this->post(route('tickets.work.start', $assigned->id))->assertNotFound();
        $other = $this->staff('custom_it_staff', 'BNX');
        $this->actingAs($other)->post(route('tickets.work.block', $assigned->id), ['reason' => 'x'])->assertForbidden();
        $this->postJson(route('tickets.arrive', $assigned->id), ['lat' => 1, 'lng' => 1])->assertForbidden();
    }

    public function test_it_dashboard_lists_tickets_of_all_their_companies_and_opens_them_without_switching(): void
    {
        $it = $this->staff('custom_it_staff');                       // aktif di BGT
        $this->company('BNX')->addMember($it, 'custom_it_staff', $this->branchOf('BNX', 'JKT'));
        $this->createTicket($this->employee('BGT'), ['title' => 'Tiket dari BGT']);
        $bnx = $this->createTicket($this->employee('BNX'), ['title' => 'Tiket dari BNX'], 'BNX');
        $this->createTicket($this->employee('TTL'), ['title' => 'Tiket dari TTL'], 'TTL');

        // Tim IT melayani seluruh grup, termasuk perusahaan tempat ia tidak terdaftar.
        $this->actingAs($it)->get(route('tickets.index', ['tab' => 'all']))->assertOk()
            ->assertSee('Tiket dari BGT')->assertSee('Tiket dari BNX')->assertSee('Tiket dari TTL')->assertSee('Perusahaan')
            ->assertViewHas('counts', fn ($c) => $c['all'] === 3 && $c['new'] === 3);
        $this->get(route('tickets.index', ['tab' => 'all', 'company' => $this->company('BNX')->id]))->assertOk()->assertDontSee('Tiket dari BGT')->assertSee('Tiket dari BNX');

        // Dibuka dari dashboard walau perusahaan aktifnya BGT, dan bisa dikerjakan dari tampilan desktop.
        $this->get(route('tickets.show', $bnx))->assertOk()->assertSee('Tiket dari BNX')->assertSee($this->company('BNX')->name);
        $this->post(route('tickets.start', $bnx))->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $this->fresh($bnx, 'BNX')->status);

        // Karyawan biasa tetap hanya melihat tiketnya sendiri; non-anggota perusahaan tidak menemukan tiketnya.
        $emp = $this->employee('BGT');
        $this->actingAs($emp)->get(route('tickets.index', ['tab' => 'all']))->assertOk()->assertDontSee('Tiket dari BGT');
        $this->get(route('tickets.show', $bnx))->assertNotFound();
    }

    public function test_it_registered_in_one_company_serves_the_whole_group_and_staff_never_pick_a_company(): void
    {
        // Tim IT hanya terdaftar di BNX.
        $it = $this->staff('custom_it_staff', 'BNX');
        $leader = $this->staff('custom_it_leader', 'BNX');
        $bgtEmployee = $this->employee('BGT');
        $ttlEmployee = $this->employee('TTL');

        // Karyawan BGT dan TTL mengirim tiket tanpa memilih perusahaan.
        $this->actingAs($bgtEmployee)->get(route('tickets.create'))->assertOk()->assertDontSee('name="company_id"', false);
        $bgt = $this->createTicket($bgtEmployee, ['title' => 'Printer BGT macet']);
        $ttl = $this->createTicket($ttlEmployee, ['title' => 'Wifi TTL mati'], 'TTL');

        // Tim IT diberi tahu walau tiketnya milik perusahaan lain, dan notifikasinya terbaca.
        $this->assertSame(2, $it->notifications()->get()->where('data.type', 'ticket_request')->count());
        $this->actingAs($it)->get(route('notifications.index'))->assertOk()->assertSee('Printer BGT macet')->assertSee('Wifi TTL mati');

        // Satu dashboard memuat tiket semua perusahaan, dan tiketnya bisa langsung dikerjakan.
        $this->get(route('tickets.index', ['tab' => 'all']))->assertOk()->assertSee('Printer BGT macet')->assertSee('Wifi TTL mati');
        $this->get(route('tickets.my'))->assertOk();
        $this->post(route('tickets.start', $bgt))->assertSessionHasNoErrors();
        $this->post(route('tickets.resolve', $bgt), ['resolution' => 'Ganti toner'])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $this->fresh($bgt)->status);

        // Leader IT BNX menugaskan staf IT ke tiket TTL dan menarik laporan perusahaan mana pun.
        $this->actingAs($leader)->post(route('tickets.assign', $ttl), ['assignee_id' => $it->id])->assertSessionHasNoErrors();
        $this->assertSame($it->id, $this->fresh($ttl, 'TTL')->assignee_id);
        $this->get(route('tickets.report', ['company' => $this->company('TTL')->id]))->assertOk()->assertSee('Wifi TTL mati')->assertSee($this->company('TTL')->name);
        $this->get(route('tickets.report', ['company' => $this->company('BGT')->id]))->assertOk()->assertSee('Printer BGT macet')->assertDontSee('Wifi TTL mati');

        // Karyawan biasa tidak ikut melebar: tetap hanya tiketnya sendiri, dan laporan tetap tertutup.
        $this->actingAs($bgtEmployee)->get(route('tickets.index', ['tab' => 'all']))->assertOk()->assertSee('Printer BGT macet')->assertDontSee('Wifi TTL mati');
        $this->get(route('tickets.report', ['company' => $this->company('TTL')->id]))->assertForbidden();
        $this->actingAs($this->staff('custom_hrd', 'BGT'))->get(route('tickets.report', ['company' => $this->company('TTL')->id]))->assertForbidden();
    }

    public function test_it_assigns_a_branch_visit_to_another_companys_branch_without_picking_a_company(): void
    {
        $leader = $this->staff('custom_it_leader', 'BNX');
        $it = $this->staff('custom_it_staff', 'BNX');
        $ttlBranch = $this->branchOf('TTL', 'SMG');

        // Daftar cabang memuat seluruh grup, diberi kode perusahaan.
        $this->actingAs($leader)->get(route('tickets.create'))->assertOk()->assertSee('Semarang (TTL)');

        $this->post(route('tickets.store'), $this->payload([
            'title' => 'Kunjungan ke cabang Semarang', 'onsite' => '1', 'visit_branch_id' => $ttlBranch->id,
            'visit_date' => '2026-11-20', 'visit_time' => '10:00', 'assignee_id' => $it->id,
        ]))->assertSessionHasNoErrors();

        // Tiket mengikuti perusahaan pemilik cabang, tanpa pengguna memilih perusahaan.
        $ticket = $this->inCompany('TTL', fn () => Ticket::query()->with('visitBranch')->latest('id')->firstOrFail());
        $this->assertSame($this->company('TTL')->id, $ticket->company_id);
        $this->assertSame('Semarang', $ticket->visitBranch->name);
        $this->assertSame($it->id, $ticket->assignee_id);

        $this->actingAs($it)->get(route('tickets.my'))->assertOk()->assertSee('Kunjungan ke cabang Semarang')->assertSee('Semarang');
    }
}
