<?php

namespace Tests\Feature\Visits;

use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Modules\Visits\Models\GpsLog;
use App\Modules\Visits\Models\VisitReport;

class CheckOutTest extends VisitTestCase
{
    public function test_check_out_with_report_completes_the_visit_and_creates_follow_ups(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit)->assertOk();
        $this->travel(45)->minutes();

        $this->checkOut($sales, $visit, [], ['wants_quotation' => true, 'needs_special_rate' => true])->assertOk();

        $fresh = $this->fresh($visit);
        $this->assertSame('done', $fresh->status->value);
        $this->assertSame('none', $fresh->review->value);
        $this->assertNotNull($fresh->checked_out_at);

        $this->inCompany('BGT', function () use ($visit, $sales): void {
            $report = VisitReport::query()->where('visit_id', $visit->id)->sole();
            $this->assertSame('interested', $report->outcome->value);
            $this->assertTrue($report->wants_quotation && $report->needs_special_rate);
            $this->assertSame(['ocean_fcl'], $report->services);

            $this->assertSame(2, GpsLog::query()->where('visit_id', $visit->id)->count());

            $interaction = Interaction::query()->where('customer_id', $visit->customer_id)->sole();
            $this->assertSame('meeting', $interaction->kind->value);
            $this->assertSame($sales->id, $interaction->user_id);

            $origins = Task::query()->where('customer_id', $visit->customer_id)->pluck('origin')->all();
            $this->assertEqualsCanonicalizing(['rule:visit_done', 'rule:visit_quotation'], $origins);
            $this->assertSame($sales->id, Task::query()->where('origin', 'rule:visit_done')->value('assignee_id'));
        });
    }

    public function test_follow_up_uses_the_chosen_date_otherwise_the_default_delay(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit)->assertOk();
        $this->travel(30)->minutes();
        $date = now()->addDays(9)->format('Y-m-d');

        $this->checkOut($sales, $visit, [], ['next_follow_up_on' => $date])->assertOk();

        $task = $this->inCompany('BGT', fn () => Task::query()->where('origin', 'rule:visit_done')->sole());
        $this->assertSame($date, $task->due_at->format('Y-m-d'));
    }

    public function test_check_out_requires_a_valid_report(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit)->assertOk();

        $this->checkOut($sales, $visit, [], ['summary' => 'singkat'])->assertStatus(422)->assertJsonValidationErrors('summary');
        $this->checkOut($sales, $visit, [], ['outcome' => 'ngawur'])->assertStatus(422)->assertJsonValidationErrors('outcome');
        $this->checkOut($sales, $visit, [], ['services' => ['bukan_layanan']])->assertStatus(422)->assertJsonValidationErrors('services.0');
        $this->checkOut($sales, $visit, [], ['next_follow_up_on' => now()->subDay()->format('Y-m-d')])->assertStatus(422)->assertJsonValidationErrors('next_follow_up_on');

        $this->assertSame('in_progress', $this->fresh($visit)->status->value);
        $this->assertSame(0, $this->inCompany('BGT', fn () => VisitReport::query()->count()));
    }

    public function test_cannot_check_out_before_check_in_or_twice(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->checkOut($sales, $visit)->assertStatus(422);

        $this->checkIn($sales, $visit)->assertOk();
        $this->checkOut($sales, $visit)->assertOk();
        $this->checkOut($sales, $visit)->assertStatus(422);
        $this->assertSame(1, $this->inCompany('BGT', fn () => VisitReport::query()->count()));
    }

    public function test_very_short_visit_and_far_check_out_are_flagged_for_review(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit)->assertOk();

        // Langsung check-out dari tempat lain: tetap tersimpan, tetapi masuk review.
        $this->checkOut($sales, $visit, ['lat' => self::LAT + 0.01])->assertOk();

        $fresh = $this->fresh($visit);
        $this->assertSame('done', $fresh->status->value);
        $this->assertSame('pending', $fresh->review->value);
        $this->assertEqualsCanonicalizing(['short_visit', 'out_of_radius'], $this->inCompany('BGT', fn () => $fresh->flags->pluck('rule.value')->all()));
    }

    public function test_the_check_out_screen_is_only_for_the_visit_owner_and_in_progress_visits(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->actingAs($sales)->get(route('visits.check-out', $visit))->assertRedirect(route('visits.show', $visit));
        $this->actingAs($sales)->get(route('visits.check-in', $visit))->assertOk()->assertSee('Check-in sekarang')->assertSee('Ambil foto');

        $this->checkIn($sales, $visit)->assertOk();
        $this->actingAs($sales)->get(route('visits.check-out', $visit))->assertOk()->assertSee('Check-out &amp; kirim laporan', false)->assertSee('Ringkasan');
        $this->actingAs($sales)->get(route('visits.check-in', $visit))->assertRedirect(route('visits.show', $visit));
        $this->actingAs($this->sales())->get(route('visits.check-out', $visit))->assertForbidden();
    }
}
