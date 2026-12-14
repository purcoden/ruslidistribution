<?php

namespace Tests\Feature\Tickets;

use App\Modules\Tickets\Support\Duration;
use Illuminate\Support\Carbon;

class TicketFlowTest extends TicketTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_employee_submits_a_ticket_and_it_staff_are_notified(): void
    {
        $it = $this->it();
        $leader = $this->staff('custom_it_leader');
        $employee = $this->employee();
        $other = $this->employee();

        $this->actingAs($employee)->get(route('tickets.create'))->assertOk()->assertSee('Jenis kendala');
        $this->post(route('tickets.store'), [])->assertSessionHasErrors(['title', 'category', 'priority', 'description']);
        $this->post(route('tickets.store'), $this->payload(['category' => 'ngawur']))->assertSessionHasErrors('category');

        $ticket = $this->createTicket($employee);

        $this->assertMatchesRegularExpression('#^TKT/BGT/\d{6}/0001$#', $ticket->number);
        $this->assertSame('open', $ticket->status);
        $this->assertSame($employee->id, $ticket->requester_id);
        $this->assertSame(1, $it->notifications()->get()->where('data.type', 'ticket_request')->count());
        $this->assertSame(1, $leader->notifications()->get()->where('data.type', 'ticket_request')->count());
        $this->assertSame(0, $employee->notifications()->count());

        // Pemohon hanya melihat tiketnya sendiri; staf IT melihat semua.
        $this->get(route('tickets.index', ['tab' => 'all']))->assertOk()->assertSee('Laptop tidak bisa menyala')->assertSee('No.');
        $this->actingAs($other)->get(route('tickets.index', ['tab' => 'all']))->assertOk()->assertDontSee('Laptop tidak bisa menyala');
        $this->get(route('tickets.show', $ticket))->assertForbidden();
        $this->actingAs($it)->get(route('tickets.index'))->assertOk()->assertSee('Laptop tidak bisa menyala');
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('Mulai pengerjaan');

        $this->assertSame('TKT/BGT/'.now()->format('Ym').'/0002', $this->createTicket($employee, ['title' => 'Email error'])->number);
    }

    public function test_duration_counts_only_work_time_and_tracks_blocked_time_separately(): void
    {
        Carbon::setTestNow('2026-11-16 09:00:00');
        $employee = $this->employee();
        $it = $this->it();
        $ticket = $this->createTicket($employee);

        Carbon::setTestNow('2026-11-16 09:10:00');   // respons 10 menit
        $this->actingAs($it)->post(route('tickets.start', $ticket))->assertSessionHasNoErrors();
        $t = $this->fresh($ticket);
        $this->assertSame('in_progress', $t->status);
        $this->assertSame($it->id, $t->assignee_id);
        $this->assertSame(600, $t->responseSeconds());

        Carbon::setTestNow('2026-11-16 09:40:00');   // kerja 30 menit lalu kendala
        $this->post(route('tickets.block', $ticket), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('tickets.block', $ticket), ['reason' => 'Menunggu sparepart RAM'])->assertSessionHasNoErrors();
        $t = $this->fresh($ticket);
        $this->assertSame('blocked', $t->status);
        $this->assertSame(1800, $t->work_seconds);
        $this->assertSame(1, $t->block_count);
        $this->assertSame(2, $employee->notifications()->get()->where('data.type', 'ticket_progress')->count());   // mulai + kendala

        Carbon::setTestNow('2026-11-16 10:40:00');   // terkendala 1 jam lalu lanjut
        $this->assertSame(3600, $this->fresh($ticket)->blockedSeconds());
        $this->post(route('tickets.start', $ticket))->assertSessionHasNoErrors();
        $t = $this->fresh($ticket);
        $this->assertSame('in_progress', $t->status);
        $this->assertSame(3600, $t->blocked_seconds);
        $this->assertNull($t->blocked_at);

        Carbon::setTestNow('2026-11-16 11:10:00');   // kerja 30 menit lagi lalu selesai
        $this->post(route('tickets.resolve', $ticket), ['resolution' => ''])->assertSessionHasErrors('resolution');
        $this->post(route('tickets.resolve', $ticket), ['resolution' => 'Mengganti RAM 8 GB'])->assertSessionHasNoErrors();
        $t = $this->fresh($ticket);

        $this->assertSame('resolved', $t->status);
        $this->assertSame(3600, $t->work_seconds);          // 30 + 30 menit, tanpa waktu terkendala
        $this->assertSame(3600, $t->blocked_seconds);
        $this->assertSame(7800, $t->totalSeconds());        // 09:00 -> 11:10
        $this->assertSame('Mengganti RAM 8 GB', $t->resolution);
        $this->assertSame(['created', 'started', 'blocked', 'resumed', 'resolved'], $t->events->pluck('type')->all());
        $this->assertSame('Menunggu sparepart RAM', $t->events->firstWhere('type', 'blocked')->note);
        $this->assertSame(4, $employee->notifications()->get()->where('data.type', 'ticket_progress')->count());   // mulai, kendala, lanjut, selesai

        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('1 j')->assertSee('Mengganti RAM 8 GB');
    }

    public function test_rules_about_who_can_do_what(): void
    {
        $employee = $this->employee();
        $it = $this->it();
        $other = $this->it();
        $leader = $this->staff('custom_it_leader');
        $ticket = $this->createTicket($employee);

        // Karyawan biasa tidak bisa mengerjakan atau menugaskan.
        $this->actingAs($employee)->post(route('tickets.start', $ticket))->assertForbidden();
        $this->post(route('tickets.assign', $ticket), ['assignee_id' => $it->id])->assertForbidden();

        // Tidak bisa selesai sebelum dimulai (durasi harus terhitung).
        $this->actingAs($it)->post(route('tickets.resolve', $ticket), ['resolution' => 'x'])->assertSessionHasErrors('resolution');
        $this->assertSame('open', $this->fresh($ticket)->status);

        // Leader menugaskan; hanya staf yang ditugaskan yang boleh mengerjakan.
        $this->actingAs($leader)->post(route('tickets.assign', $ticket), ['assignee_id' => $it->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $it->notifications()->get()->where('data.type', 'ticket_assigned')->count());
        $this->post(route('tickets.assign', $ticket), ['assignee_id' => 999999])->assertSessionHasErrors('assignee_id');
        $this->assertSame($it->id, $this->fresh($ticket)->assignee_id);
        $this->actingAs($other)->post(route('tickets.start', $ticket))->assertForbidden();
        $this->actingAs($it)->post(route('tickets.start', $ticket))->assertSessionHasNoErrors();
    }

    public function test_cancel_rules_and_running_time_is_closed(): void
    {
        Carbon::setTestNow('2026-11-16 09:00:00');
        $employee = $this->employee();
        $it = $this->it();
        $leader = $this->staff('custom_it_leader');

        $a = $this->createTicket($employee, ['title' => 'Batal sebelum dikerjakan']);
        $this->actingAs($employee)->post(route('tickets.cancel', $a), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('tickets.cancel', $a), ['reason' => 'Sudah normal sendiri'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $this->fresh($a)->status);

        $b = $this->createTicket($employee, ['title' => 'Sudah dikerjakan']);
        $this->actingAs($it)->post(route('tickets.start', $b));
        Carbon::setTestNow('2026-11-16 09:20:00');
        $this->actingAs($employee)->post(route('tickets.cancel', $b), ['reason' => 'tidak jadi'])->assertForbidden();   // sudah dikerjakan
        $this->actingAs($leader)->post(route('tickets.cancel', $b), ['reason' => 'Duplikat tiket'])->assertSessionHasNoErrors();
        $t = $this->fresh($b);
        $this->assertSame('cancelled', $t->status);
        $this->assertSame(1200, $t->work_seconds);
        $this->assertNull($t->work_started_at);
        $this->actingAs($it)->post(route('tickets.start', $b))->assertSessionHasErrors('ticket');
    }

    public function test_employees_never_see_other_peoples_tickets_but_the_it_team_serves_the_whole_group(): void
    {
        $bgt = $this->employee('BGT');
        $this->createTicket($bgt, ['title' => 'Tiket BGT rahasia']);
        $bnxEmployee = $this->employee('BNX');
        $bnxIt = $this->staff('custom_it_staff', 'BNX');

        // Karyawan perusahaan lain tidak melihat apa pun; rekan satu perusahaan pun tidak.
        $this->actingAs($bnxEmployee)->get(route('tickets.index', ['tab' => 'all']))->assertOk()->assertDontSee('Tiket BGT rahasia');
        $this->actingAs($this->employee('BGT'))->get(route('tickets.index', ['tab' => 'all']))->assertOk()->assertDontSee('Tiket BGT rahasia');

        // Staf IT hanya terdaftar di BNX, tetapi melayani seluruh grup.
        $this->actingAs($bnxIt)->get(route('tickets.index', ['tab' => 'all']))->assertOk()->assertSee('Tiket BGT rahasia');
    }

    public function test_duration_format(): void
    {
        $this->assertSame('—', Duration::human(null));
        $this->assertSame('45 d', Duration::human(45));
        $this->assertSame('35 m', Duration::human(2100));
        $this->assertSame('1 j', Duration::human(3600));
        $this->assertSame('2 j 15 m', Duration::human(8100));
        $this->assertSame('1 hari 2 j', Duration::human(93600));
    }
}
