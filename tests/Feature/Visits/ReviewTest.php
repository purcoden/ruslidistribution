<?php

namespace Tests\Feature\Visits;

class ReviewTest extends VisitTestCase
{
    private function flaggedVisit(): array
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit, ['accuracy_m' => 500])->assertOk();

        return [$sales, $visit];
    }

    public function test_supervisor_validates_a_flagged_visit(): void
    {
        [, $visit] = $this->flaggedVisit();
        $supervisor = $this->supervisor();

        $this->actingAs($supervisor)->get(route('visits.show', $visit))->assertOk()->assertSee('Akurasi GPS rendah')->assertSee('Validasi');
        $this->actingAs($supervisor)->patch(route('visits.review', $visit), ['decision' => 'validate'])->assertSessionHas('status', 'Kunjungan divalidasi.');

        $fresh = $this->fresh($visit);
        $this->assertSame('validated', $fresh->review->value);
        $this->assertSame($supervisor->id, $fresh->reviewed_by);
    }

    public function test_rejecting_needs_a_note_and_is_final(): void
    {
        [, $visit] = $this->flaggedVisit();
        $supervisor = $this->supervisor();

        $this->actingAs($supervisor)->patch(route('visits.review', $visit), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($supervisor)->patch(route('visits.review', $visit), ['decision' => 'reject', 'note' => 'Foto tidak sesuai lokasi'])->assertSessionHas('status');
        $this->assertSame('rejected', $this->fresh($visit)->review->value);

        $this->actingAs($supervisor)->patch(route('visits.review', $visit), ['decision' => 'validate'])->assertSessionHasErrors('decision');
        $this->assertSame('rejected', $this->fresh($visit)->review->value);
    }

    public function test_clean_visit_has_nothing_to_review(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit)->assertOk();

        $this->actingAs($this->supervisor())->patch(route('visits.review', $visit), ['decision' => 'validate'])->assertSessionHasErrors('decision');
        $this->assertSame('none', $this->fresh($visit)->review->value);
    }

    public function test_the_visit_owner_cannot_review_their_own_visit(): void
    {
        [$sales, $visit] = $this->flaggedVisit();

        $this->actingAs($sales)->patch(route('visits.review', $visit), ['decision' => 'validate'])->assertForbidden();
        $this->actingAs($sales)->get(route('visits.show', $visit))->assertOk()->assertDontSee('Validasi');
    }

    public function test_review_tab_lists_only_flagged_visits(): void
    {
        [, $flagged] = $this->flaggedVisit();
        $cleanSales = $this->sales();
        $clean = $this->visitFor($cleanSales, $this->customerFor($cleanSales, 'BGT', ['name' => 'PT Bersih Sekali']));
        $this->checkIn($cleanSales, $clean)->assertOk();

        $this->actingAs($this->supervisor())->get(route('visits.index', ['tab' => 'review']))
            ->assertOk()->assertSee('Perlu review · 1')->assertSee($this->inCompany('BGT', fn () => $flagged->customer->name))->assertDontSee('PT Bersih Sekali');
    }
}
