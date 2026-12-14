<?php

namespace Tests\Feature\Visits;

use App\Modules\Visits\Models\Visit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ClarificationAndReportTest extends VisitTestCase
{
    private function flagged(): array
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit, ['accuracy_m' => 500])->assertOk();

        return [$sales, $visit];
    }

    public function test_supervisor_requests_clarification_and_the_visit_stays_pending_review(): void
    {
        [$sales, $visit] = $this->flagged();
        $spv = $this->supervisor();

        $this->actingAs($spv)->post(route('visits.clarify', $visit), [])->assertSessionHasErrors('note');
        $this->post(route('visits.clarify', $visit), ['note' => 'Kenapa akurasi GPS rendah?'])->assertSessionHas('status', 'Permintaan klarifikasi dikirim ke sales.');

        $fresh = $this->fresh($visit);
        $this->assertSame('pending', $fresh->review->value);
        $this->assertSame('Kenapa akurasi GPS rendah?', $fresh->clarification_note);
        $this->assertSame($spv->id, $fresh->clarification_by);
        $this->assertSame(1, $sales->notifications()->get()->where('data.type', 'visit_clarification')->count());

        $this->get(route('visits.show', $visit))->assertSee('Klarifikasi diminta')->assertSee('Menunggu jawaban sales')->assertDontSee('Minta klarifikasi sales');
    }

    public function test_only_the_owner_answers_once_and_the_supervisor_is_notified(): void
    {
        [$sales, $visit] = $this->flagged();
        $spv = $this->supervisor();
        $this->actingAs($spv)->post(route('visits.clarify', $visit), ['note' => 'Jelaskan']);

        $this->actingAs($this->sales())->post(route('visits.clarification', $visit), ['reply' => 'x'])->assertForbidden();
        $this->actingAs($sales)->get(route('visits.show', $visit))->assertSee('Penjelasan Anda');
        $this->post(route('visits.clarification', $visit), ['reply' => ''])->assertSessionHasErrors('reply');
        $this->post(route('visits.clarification', $visit), ['reply' => 'Kami di basement gedung.'])->assertSessionHas('status', 'Penjelasan terkirim ke supervisor.');
        $this->post(route('visits.clarification', $visit), ['reply' => 'Lagi'])->assertSessionHasErrors('reply');

        $fresh = $this->fresh($visit);
        $this->assertSame('Kami di basement gedung.', $fresh->clarification_reply);
        $this->assertSame(1, $spv->notifications()->get()->where('data.type', 'visit_clarification_answered')->count());

        $this->actingAs($spv)->get(route('visits.show', $visit))->assertSee('Kami di basement gedung.')->assertSee('Minta klarifikasi sales');
    }

    public function test_clarification_is_refused_for_sales_other_tenants_and_decided_reviews(): void
    {
        [$sales, $visit] = $this->flagged();

        $this->actingAs($sales)->post(route('visits.clarify', $visit), ['note' => 'x'])->assertForbidden();
        $this->actingAs($this->supervisor('BNX'))->post(route('visits.clarify', $visit), ['note' => 'x'])->assertNotFound();

        $spv = $this->supervisor();
        $this->actingAs($spv)->patch(route('visits.review', $visit), ['decision' => 'validate']);
        $this->post(route('visits.clarify', $visit), ['note' => 'x'])->assertSessionHasErrors('note');
        $this->actingAs($sales)->post(route('visits.clarification', $visit), ['reply' => 'x'])->assertSessionHasErrors('reply');
    }

    public function test_monthly_report_aggregates_per_sales(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $at = now()->startOfMonth()->addDays(2)->setTime(10, 0);

        $done = $this->visitFor($a);
        $this->actingAs($a);
        $done->forceFill(['approval' => 'approved'])->save();
        $this->checkIn($a, $done)->assertOk();
        $this->travel(30)->minutes();
        $this->checkOut($a, $done, [], ['outcome' => 'interested', 'wants_quotation' => true])->assertOk();
        $this->travelBack();
        $this->inCompany('BGT', fn () => Visit::query()->whereKey($done->id)->update(['scheduled_at' => $at]));

        $cancelled = $this->visitFor($b, null, ['scheduled_at' => $at]);
        $cancelled->forceFill(['status' => 'cancelled'])->save();
        $this->visitFor($b, null, ['scheduled_at' => $at->addDay()]);
        $this->visitFor($b, null, ['scheduled_at' => now()->startOfMonth()->subMonth()->setTime(9, 0)]);        // bulan lain

        $response = $this->actingAs($this->supervisor())->get(route('visits.index', ['tab' => 'report']))->assertOk();
        $response->assertSee('Laporan kunjungan '.now()->translatedFormat('F Y'));
        $rows = $response->viewData('extra')['rows'];
        $byName = $rows->keyBy('name');

        $this->assertSame(1, $byName[$a->name]['done']);
        $this->assertSame(1, $byName[$a->name]['interested']);
        $this->assertSame(1, $byName[$a->name]['quotation']);
        $this->assertSame(30, $byName[$a->name]['avg_minutes']);
        $this->assertSame(1, $byName[$b->name]['cancelled']);
        $this->assertSame(1, $byName[$b->name]['planned']);
        $this->assertSame(2, $response->viewData('extra')['total']['planned']);

        $this->actingAs($this->sales())->get(route('visits.index', ['tab' => 'report']))->assertNotFound();
    }

    public function test_checkout_report_can_carry_attachments_that_only_authorised_users_download(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit)->assertOk();
        $files = [UploadedFile::fake()->image('foto-gudang.jpg'), UploadedFile::fake()->create('penawaran.pdf', 100, 'application/pdf')];

        $this->actingAs($sales)->post(route('visits.check-out.store', $visit), $this->gps() + $this->report() + ['attachments' => $files], ['Accept' => 'application/json'])->assertOk();

        $stored = $this->inCompany('BGT', fn () => $visit->attachments()->get());
        $this->assertSame(['foto-gudang.jpg', 'penawaran.pdf'], $stored->pluck('original_name')->all());
        Storage::disk('local')->assertExists($stored[0]->path);

        $this->get(route('visits.show', $visit))->assertSee('Lampiran laporan')->assertSee('penawaran.pdf');
        $this->get(route('visits.attachment', [$visit, $stored[0]]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->sales())->get(route('visits.attachment', [$visit, $stored[0]]))->assertForbidden();
        $other = $this->visitFor($sales);
        $this->actingAs($sales)->get(route('visits.attachment', [$other, $stored[0]]))->assertNotFound();
    }

    public function test_attachment_limits_are_enforced_and_the_checkout_is_not_saved_when_rejected(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit)->assertOk();
        $this->actingAs($sales);
        $send = fn (array $files) => $this->post(route('visits.check-out.store', $visit), $this->gps() + $this->report() + ['attachments' => $files], ['Accept' => 'application/json']);

        $send([UploadedFile::fake()->create('a.pdf', 10), UploadedFile::fake()->create('b.pdf', 10), UploadedFile::fake()->create('c.pdf', 10), UploadedFile::fake()->create('d.pdf', 10)])->assertStatus(422)->assertJsonValidationErrors('attachments');
        $send([UploadedFile::fake()->create('x.exe', 10)])->assertStatus(422)->assertJsonValidationErrors('attachments.0');
        $send([UploadedFile::fake()->create('besar.pdf', 6000, 'application/pdf')])->assertStatus(422)->assertJsonValidationErrors('attachments.0');

        $this->assertSame('in_progress', $this->fresh($visit)->status->value);
    }
}
