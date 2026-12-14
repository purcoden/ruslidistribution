<?php

namespace Tests\Feature\Tickets;

use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class TicketExtrasTest extends TicketTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function png(string $name = 'layar.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 400, 300);
    }

    public function test_attachments_on_creation_are_stored_privately_and_only_visible_to_those_who_can_see_the_ticket(): void
    {
        $employee = $this->employee();
        $other = $this->employee();
        $it = $this->it();

        $this->actingAs($employee)->post(route('tickets.store'), $this->payload(['attachments' => [$this->png('error.png'), UploadedFile::fake()->createWithContent('log.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF")]]))->assertSessionHasNoErrors();
        $ticket = $this->inCompany('BGT', fn () => Ticket::query()->with('attachments')->latest('id')->firstOrFail());
        $this->assertCount(2, $ticket->attachments);
        Storage::disk('local')->assertExists($ticket->attachments[0]->path);

        $image = $ticket->attachments->firstWhere('mime', 'image/png');
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee(route('tickets.file', $image->id), false)->assertSee('log.pdf');
        $this->get(route('tickets.file', $image->id))->assertOk()->assertHeader('content-type', 'image/png')->assertHeader('x-content-type-options', 'nosniff');

        // Tim IT boleh membuka; karyawan lain dan pengguna tanpa sesi tidak.
        $this->actingAs($it)->get(route('tickets.file', $image->id))->assertOk();
        $this->actingAs($other)->get(route('tickets.file', $image->id))->assertForbidden();
        $this->get(route('tickets.file', 999999))->assertNotFound();
    }

    public function test_attachment_rules_reject_bad_types_too_many_files_and_disguised_files(): void
    {
        $employee = $this->employee();
        $this->actingAs($employee);

        $this->post(route('tickets.store'), $this->payload(['attachments' => [UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream')]]))->assertSessionHasErrors('attachments.0');
        $this->post(route('tickets.store'), $this->payload(['attachments' => [$this->png('1.png'), $this->png('2.png'), $this->png('3.png'), $this->png('4.png')]]))->assertSessionHasErrors('attachments');
        $this->post(route('tickets.store'), $this->payload(['attachments' => [UploadedFile::fake()->create('besar.pdf', 6000, 'application/pdf')]]))->assertSessionHasErrors('attachments.0');

        // Berkas teks yang menyamar sebagai .png ditolak berdasarkan isinya.
        $fake = UploadedFile::fake()->createWithContent('palsu.png', '<?php echo "x";');
        $this->post(route('tickets.store'), $this->payload(['attachments' => [$fake]]))->assertSessionHasErrors('attachments');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Ticket::query()->count()));
        $this->assertSame(0, $this->inCompany('BGT', fn () => TicketAttachment::query()->count()));
    }

    public function test_comments_work_both_ways_with_attachments_and_notifications(): void
    {
        $employee = $this->employee();
        $it = $this->it();
        $other = $this->employee();
        $ticket = $this->createTicket($employee);
        $this->actingAs($it)->post(route('tickets.start', $ticket));

        // IT bertanya -> pemohon diberi tahu.
        $this->post(route('tickets.comment', $ticket), ['body' => ''])->assertSessionHasErrors('body');
        $this->post(route('tickets.comment', $ticket), ['body' => 'Sudah coba restart?'])->assertSessionHasNoErrors();
        $this->assertSame(1, $employee->notifications()->get()->where('data.type', 'ticket_comment')->count());

        // Pemohon membalas dengan screenshot -> staf IT yang mengerjakan diberi tahu.
        $this->actingAs($employee)->post(route('tickets.comment', $ticket), ['body' => 'Sudah, ini hasilnya', 'attachments' => [$this->png('hasil.png')]])->assertSessionHasNoErrors();
        $this->assertSame(1, $it->notifications()->get()->where('data.type', 'ticket_comment')->count());
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('Sudah coba restart?')->assertSee('Sudah, ini hasilnya')->assertSee('hasil.png');
        $this->assertSame(1, $this->inCompany('BGT', fn () => TicketAttachment::query()->whereNotNull('event_id')->count()));

        // Orang lain tidak bisa berkomentar; tiket dibatalkan tidak bisa dikomentari.
        $this->actingAs($other)->post(route('tickets.comment', $ticket), ['body' => 'nimbrung'])->assertForbidden();
        $this->actingAs($this->staff('custom_it_leader'))->post(route('tickets.cancel', $ticket), ['reason' => 'dobel']);
        $this->actingAs($employee)->post(route('tickets.comment', $ticket), ['body' => 'masih ada?'])->assertForbidden();
    }

    public function test_requester_can_reopen_a_resolved_ticket_within_the_window_and_work_time_keeps_adding_up(): void
    {
        Carbon::setTestNow('2026-11-17 09:00:00');
        $employee = $this->employee();
        $it = $this->it();
        $ticket = $this->createTicket($employee);

        $this->actingAs($it)->post(route('tickets.start', $ticket));
        Carbon::setTestNow('2026-11-17 09:30:00');
        $this->post(route('tickets.resolve', $ticket), ['resolution' => 'Restart AP']);

        // Belum selesai? tidak bisa dibuka kembali. Setelah selesai: pemohon bisa, orang lain tidak.
        $this->actingAs($this->employee())->post(route('tickets.reopen', $ticket), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($employee)->post(route('tickets.reopen', $ticket), ['reason' => ''])->assertSessionHasErrors('reason');

        Carbon::setTestNow('2026-11-17 13:00:00');
        $this->actingAs($employee)->get(route('tickets.show', $ticket))->assertSee('Kendala muncul lagi?');
        $this->post(route('tickets.reopen', $ticket), ['reason' => 'Wifi putus lagi'])->assertSessionHasNoErrors();
        $t = $this->fresh($ticket);
        $this->assertSame('open', $t->status);
        $this->assertNull($t->resolved_at);
        $this->assertSame(1, $t->reopen_count);
        $this->assertSame(1800, $t->work_seconds);   // kerja sebelumnya tetap terhitung
        $this->assertSame(1, $it->notifications()->get()->where('data.type', 'ticket_request')->where('data.title', 'Tiket dibuka kembali')->count());

        // Staf yang sama melanjutkan (bukan mulai baru) lalu menyelesaikan lagi: durasi menumpuk.
        $this->actingAs($it)->post(route('tickets.start', $ticket));
        Carbon::setTestNow('2026-11-17 13:20:00');
        $this->post(route('tickets.resolve', $ticket), ['resolution' => 'Ganti kabel'])->assertSessionHasNoErrors();
        $t = $this->fresh($ticket);
        $this->assertSame(3000, $t->work_seconds);   // 30 + 20 menit
        $this->assertSame(['created', 'started', 'resolved', 'reopened', 'resumed', 'resolved'], $t->events->pluck('type')->all());

        // Lewat batas hari: pemohon tidak bisa lagi, tetapi leader IT masih bisa.
        Carbon::setTestNow('2026-11-30 09:00:00');
        $this->actingAs($employee)->post(route('tickets.reopen', $ticket), ['reason' => 'lagi'])->assertForbidden();
        $this->actingAs($this->staff('custom_it_leader'))->post(route('tickets.reopen', $ticket), ['reason' => 'audit'])->assertSessionHasNoErrors();
    }

    public function test_leader_can_reassign_a_ticket_that_is_being_worked_and_the_time_is_closed_correctly(): void
    {
        Carbon::setTestNow('2026-11-17 09:00:00');
        $employee = $this->employee();
        $a = $this->it();
        $b = $this->it();
        $leader = $this->staff('custom_it_leader');
        $ticket = $this->createTicket($employee);

        $this->actingAs($a)->post(route('tickets.start', $ticket));
        Carbon::setTestNow('2026-11-17 09:40:00');
        $this->actingAs($leader)->get(route('tickets.show', $ticket))->assertOk()->assertSee('Alihkan staf IT')->assertSee('sedang dikerjakan');
        $this->post(route('tickets.assign', $ticket), ['assignee_id' => $a->id])->assertSessionHasErrors('assignee_id');

        $this->post(route('tickets.assign', $ticket), ['assignee_id' => $b->id])->assertSessionHasNoErrors();
        $t = $this->fresh($ticket);
        $this->assertSame($b->id, $t->assignee_id);
        $this->assertSame('open', $t->status);
        $this->assertNull($t->work_started_at);
        $this->assertSame(2400, $t->work_seconds);   // 40 menit milik staf pertama terhitung
        $this->assertStringContainsString('Dialihkan dari '.$a->name.' ke '.$b->name, $t->events->last()->note);
        $this->assertSame(1, $b->notifications()->get()->where('data.type', 'ticket_assigned')->count());

        // Staf lama tidak bisa lagi mengerjakan; staf baru melanjutkan.
        $this->actingAs($a)->post(route('tickets.start', $ticket))->assertForbidden();
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->actingAs($b)->post(route('tickets.start', $ticket))->assertSessionHasNoErrors();
        Carbon::setTestNow('2026-11-17 10:10:00');
        $this->post(route('tickets.resolve', $ticket), ['resolution' => 'Selesai oleh staf kedua']);
        $this->assertSame(3000, $this->fresh($ticket)->work_seconds);   // 40 + 10 menit
        $this->assertSame(['created', 'started', 'assigned', 'resumed', 'resolved'], $this->fresh($ticket)->events->pluck('type')->all());

        // Tiket yang sudah selesai tidak bisa dialihkan.
        $this->actingAs($leader)->post(route('tickets.assign', $ticket), ['assignee_id' => $a->id])->assertSessionHasErrors('assignee_id');
    }

    public function test_reassigning_a_blocked_ticket_closes_the_blocked_time_and_an_onsite_visit_needs_a_new_arrival(): void
    {
        Carbon::setTestNow('2026-11-17 08:00:00');
        $a = $this->it();
        $b = $this->it();
        $leader = $this->staff('custom_it_leader');
        $this->actingAs($leader)->post(route('tickets.store'), $this->payload(['assignee_id' => $a->id, 'onsite' => '1', 'visit_branch_id' => $this->branchOf('BGT', 'SBY')->id, 'visit_date' => '2026-11-17']));
        $ticket = $this->inCompany('BGT', fn () => Ticket::query()->latest('id')->firstOrFail());

        $this->actingAs($a)->post(route('tickets.start', $ticket));
        Carbon::setTestNow('2026-11-17 09:00:00');
        $this->postJson(route('tickets.arrive', $ticket->id), ['lat' => -7.2, 'lng' => 112.7])->assertOk();
        Carbon::setTestNow('2026-11-17 09:30:00');
        $this->post(route('tickets.block', $ticket), ['reason' => 'Menunggu sparepart']);
        Carbon::setTestNow('2026-11-17 11:30:00');
        $this->actingAs($leader)->post(route('tickets.assign', $ticket), ['assignee_id' => $b->id])->assertSessionHasNoErrors();

        $t = $this->fresh($ticket);
        $this->assertSame(5400, $t->work_seconds);      // 08:00 -> 09:30
        $this->assertSame(7200, $t->blocked_seconds);   // 09:30 -> 11:30
        $this->assertNull($t->blocked_at);
        $this->assertNull($t->arrived_at);              // staf baru mencatat tiba sendiri
        $this->actingAs($b)->postJson(route('tickets.arrive', $ticket->id), ['lat' => -7.2, 'lng' => 112.7])->assertStatus(422);   // harus berangkat dulu
    }

    public function test_sla_targets_follow_priority_and_flag_breaches(): void
    {
        Carbon::setTestNow('2026-11-17 09:00:00');
        $employee = $this->employee();
        $it = $this->it();
        $urgent = $this->createTicket($employee, ['priority' => 'urgent', 'title' => 'Server mati']);
        $low = $this->createTicket($employee, ['priority' => 'low', 'title' => 'Mouse lambat']);

        $u = $this->fresh($urgent);
        $this->assertSame('2026-11-17 09:30', $u->responseDueAt()->format('Y-m-d H:i'));   // urgent: 30 menit
        $this->assertSame('2026-11-17 13:00', $u->resolveDueAt()->format('Y-m-d H:i'));    // urgent: 4 jam
        $this->assertFalse($u->slaBreached());

        // Satu jam tanpa disentuh: urgent melewati batas respons, low masih aman.
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->assertTrue($this->fresh($urgent)->slaBreached());
        $this->assertTrue($this->fresh($urgent)->responseBreached());
        $this->assertFalse($this->fresh($low)->slaBreached());
        $this->actingAs($it)->get(route('tickets.index', ['tab' => 'new']))->assertOk()->assertSee('Melewati SLA');
        $this->get(route('tickets.show', $urgent))->assertOk()->assertSee('Target SLA')->assertSee('Melewati SLA');

        // Dikerjakan terlambat tetap tercatat melanggar respons walau sudah selesai tepat waktu; selesai dalam batas.
        $this->post(route('tickets.start', $urgent));
        Carbon::setTestNow('2026-11-17 10:30:00');
        $this->post(route('tickets.resolve', $urgent), ['resolution' => 'Restart']);
        $r = $this->fresh($urgent);
        $this->assertTrue($r->responseBreached());
        $this->assertFalse($r->resolveBreached());
        $this->assertFalse($r->slaBreached());   // sudah tidak berjalan
    }
}
