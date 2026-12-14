<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\WeeklyPlan;
use Carbon\CarbonImmutable;

class CalendarAndPlanTest extends VisitTestCase
{
    private function planned(User $sales, CarbonImmutable $at, string $approval = 'pending'): Visit
    {
        $visit = $this->visitFor($sales, null, ['scheduled_at' => $at, 'purpose' => 'Presentasi']);
        $visit->forceFill(['approval' => $approval])->save();

        return $visit;
    }

    public function test_calendar_tab_shows_visits_of_the_month_within_access_scope(): void
    {
        $sales = $this->sales();
        $other = $this->sales();
        $mine = $this->planned($sales, CarbonImmutable::now()->setTime(10, 0));
        $theirs = $this->planned($other, CarbonImmutable::now()->setTime(11, 0));
        $mineName = $this->inCompany('BGT', fn () => $mine->customer->name);
        $theirsName = $this->inCompany('BGT', fn () => $theirs->customer->name);

        $this->actingAs($sales)->get(route('visits.index', ['tab' => 'calendar']))->assertOk()
            ->assertSee(now()->translatedFormat('F Y'))
            ->assertSee($mineName)
            ->assertDontSee($theirsName);

        $this->get(route('visits.index', ['tab' => 'calendar', 'month' => now()->addMonth()->format('Y-m')]))->assertOk()->assertDontSee($mineName);
        $this->get(route('visits.index', ['tab' => 'calendar', 'month' => 'bukan-bulan']))->assertSessionHasErrors('month');
    }

    public function test_index_shows_kpi_cards(): void
    {
        $sales = $this->sales();
        $this->planned($sales, CarbonImmutable::now()->setTime(10, 0));

        $this->actingAs($sales)->get(route('visits.index'))->assertOk()->assertSee('Selesai bulan ini')->assertSee('Menunggu review');
    }

    public function test_weekly_plan_tab_is_for_supervisors_only(): void
    {
        $this->actingAs($this->sales())->get(route('visits.index', ['tab' => 'plan']))->assertNotFound();
        $this->actingAs($this->supervisor())->get(route('visits.index', ['tab' => 'plan']))->assertOk()->assertSee('Rencana minggu');
    }

    public function test_weekly_plan_groups_visits_per_sales_and_day(): void
    {
        $sales = $this->sales();
        $monday = CarbonImmutable::now()->startOfWeek();
        $this->planned($sales, $monday->setTime(9, 0));
        $this->planned($sales, $monday->setTime(14, 0));
        $this->planned($sales, $monday->addDays(2)->setTime(9, 0), 'approved');
        $this->planned($sales, $monday->addWeek()->setTime(9, 0));        // minggu lain

        $plans = $this->inCompany('BGT', fn () => (new WeeklyPlan)->build(Visit::query(), $monday));

        $this->assertCount(1, $plans);
        $this->assertSame([2, 0, 1, 0, 0, 0, 0], $plans[0]['days']);
        $this->assertSame(3, $plans[0]['total']);
        $this->assertSame(2, $plans[0]['pending']);
        $this->assertSame('pending', $plans[0]['status']);
        $this->assertSame($monday->format('o-\WW'), WeeklyPlan::weekKey($monday));
        $this->assertTrue(WeeklyPlan::parseWeek(WeeklyPlan::weekKey($monday))->equalTo($monday));
        $this->assertTrue(WeeklyPlan::parseWeek('ngawur')->equalTo($monday));
    }

    public function test_supervisor_approves_a_whole_week_and_sales_is_notified(): void
    {
        $sales = $this->sales();
        $supervisor = $this->supervisor();
        $monday = CarbonImmutable::now()->startOfWeek();
        $a = $this->planned($sales, $monday->setTime(9, 0));
        $b = $this->planned($sales, $monday->addDay()->setTime(9, 0));
        $nextWeek = $this->planned($sales, $monday->addWeek()->setTime(9, 0));

        $this->actingAs($supervisor)->post(route('visits.plan'), ['user_id' => $sales->id, 'week' => WeeklyPlan::weekKey($monday), 'decision' => 'approve'])
            ->assertSessionHas('status', '2 jadwal disetujui.');

        $this->assertSame('approved', $this->fresh($a)->approval->value);
        $this->assertSame('approved', $this->fresh($b)->approval->value);
        $this->assertSame('pending', $this->fresh($nextWeek)->approval->value);
        $this->assertSame(2, $sales->notifications()->count());
    }

    public function test_rejecting_a_week_needs_a_note_and_cancels_the_visits(): void
    {
        $sales = $this->sales();
        $monday = CarbonImmutable::now()->startOfWeek();
        $a = $this->planned($sales, $monday->setTime(9, 0));
        $payload = ['user_id' => $sales->id, 'week' => WeeklyPlan::weekKey($monday), 'decision' => 'reject'];

        $this->actingAs($this->supervisor())->post(route('visits.plan'), $payload)->assertSessionHasErrors('note');
        $this->post(route('visits.plan'), $payload + ['note' => 'Bentrok dengan rapat'])->assertSessionHas('status', '1 jadwal ditolak.');

        $this->assertSame('rejected', $this->fresh($a)->approval->value);
        $this->assertSame('cancelled', $this->fresh($a)->status->value);
    }

    public function test_sales_and_other_tenants_cannot_decide_a_plan(): void
    {
        $sales = $this->sales();
        $monday = CarbonImmutable::now()->startOfWeek();
        $a = $this->planned($sales, $monday->setTime(9, 0));
        $payload = ['user_id' => $sales->id, 'week' => WeeklyPlan::weekKey($monday), 'decision' => 'approve'];

        $this->actingAs($this->sales())->post(route('visits.plan'), $payload)->assertSessionHasErrors('decision');
        $this->actingAs($this->supervisor('BNX'))->post(route('visits.plan'), $payload)->assertSessionHasErrors('decision');
        $this->assertSame('pending', $this->fresh($a)->approval->value);
    }

    public function test_show_page_has_map_data_and_integrity_tiles(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $visit->forceFill(['approval' => 'approved'])->save();
        $this->checkIn($sales, $visit, ['accuracy_m' => 250])->assertOk();

        $response = $this->get(route('visits.show', $visit))->assertOk();
        $response->assertSee('Pemeriksaan integritas')->assertSee('Jarak check-in')->assertSee('Ditandai')->assertSee('visitMap(', false);
        $response->assertViewHas('map', fn ($map) => $map['radius'] === 150 && count($map['points']) === 1 && $map['points'][0]['accuracy'] === 250);
    }

    public function test_csp_allows_openstreetmap_tiles_only_for_images(): void
    {
        config(['crm.security.csp' => true]);

        $csp = $this->actingAs($this->sales())->get(route('visits.index'))->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("img-src 'self' data: blob: https://*.tile.openstreetmap.org", $csp);
        $this->assertStringContainsString("connect-src 'self';", $csp);
    }

    public function test_list_and_detail_share_one_screen_and_respect_access(): void
    {
        $sales = $this->sales();
        $other = $this->sales();
        $mine = $this->planned($sales, CarbonImmutable::now()->setTime(10, 0), 'approved');
        $theirs = $this->planned($other, CarbonImmutable::now()->setTime(11, 0));
        $name = $this->inCompany('BGT', fn () => $mine->customer->name);

        $this->actingAs($sales)->get(route('visits.index', ['tab' => 'today', 'v' => $mine->id]))->assertOk()
            ->assertSee('Detail kunjungan')->assertSee('Buka detail lengkap')->assertSee('Check-in')->assertViewHas('selected', fn ($v) => $v->id === $mine->id);
        $this->get(route('visits.index', ['tab' => 'today', 'v' => $theirs->id]))->assertOk()->assertViewHas('selected', null);
        $this->get(route('visits.index', ['tab' => 'today']))->assertSee('Pilih kunjungan di sebelah kiri');
        $this->assertNotEmpty($name);
    }
}
