<?php

namespace Tests\Feature\Analytics;

use App\Modules\Analytics\Models\Target;

class TargetSettingsTest extends AnalyticsTestCase
{
    private function targets(int $userId, string $month = '2026-11'): array
    {
        return $this->inCompany('BGT', fn () => Target::query()->where('user_id', $userId)->whereDate('month', $month.'-01')->get()->mapWithKeys(fn ($t) => [$t->metric->value => $t->value])->all());
    }

    private function seedTarget(int $userId, string $month, string $metric, int $value): void
    {
        $this->inCompany('BGT', fn () => (new Target(['user_id' => $userId, 'month' => $month.'-01', 'metric' => $metric, 'value' => $value]))->save());
    }

    public function test_distribute_evenly_gives_the_remainder_to_the_first_sales_so_the_sum_matches(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $c = $this->sales();

        $this->actingAs($this->admin())->post(route('targets.distribute'), ['month' => '2026-11', 'metric' => 'visits', 'total' => '100', 'mode' => 'even'])
            ->assertSessionHas('status');

        $sum = array_sum(array_map(fn ($u) => $this->targets($u->id)['visits'] ?? 0, [$a, $b, $c]));
        $this->assertSame(100, $sum);
        $values = array_map(fn ($u) => $this->targets($u->id)['visits'], [$a, $b, $c]);
        $this->assertSame([33, 33, 34], collect($values)->sort()->values()->all());
    }

    public function test_distribute_by_actual_follows_last_months_results_and_falls_back_to_even(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->opp($a, 'won', 300_000_000, now()->setDate(2026, 10, 10));
        $this->opp($b, 'won', 100_000_000, now()->setDate(2026, 10, 12));
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('targets.distribute'), ['month' => '2026-11', 'metric' => 'revenue', 'total' => '2.000.000.000', 'mode' => 'actual'])->assertSessionHasNoErrors();
        $this->assertSame(1_500_000_000, $this->targets($a->id)['revenue']);
        $this->assertSame(500_000_000, $this->targets($b->id)['revenue']);

        // Tanpa realisasi sama sekali: dibagi rata.
        $this->post(route('targets.distribute'), ['month' => '2026-11', 'metric' => 'quotations', 'total' => '10', 'mode' => 'actual']);
        $this->assertSame(5, $this->targets($a->id)['quotations']);
        $this->assertSame(5, $this->targets($b->id)['quotations']);
    }

    public function test_distribute_validates_and_respects_permissions_and_branches(): void
    {
        $jkt = $this->sales('BGT', 'JKT');
        $sby = $this->sales('BGT', 'SBY');
        $payload = ['month' => '2026-11', 'metric' => 'visits', 'total' => '10', 'mode' => 'even'];

        $this->actingAs($jkt)->post(route('targets.distribute'), $payload)->assertForbidden();
        $this->actingAs($this->supervisor())->post(route('targets.distribute'), $payload)->assertForbidden();

        $manager = $this->actingAs($this->manager('JKT'));
        $manager->post(route('targets.distribute'), ['total' => '0'] + $payload)->assertSessionHasErrors('total');
        $manager->post(route('targets.distribute'), ['metric' => 'ngawur'] + $payload)->assertSessionHasErrors('metric');
        $manager->post(route('targets.distribute'), ['mode' => 'acak'] + $payload)->assertSessionHasErrors('mode');
        $manager->post(route('targets.distribute'), $payload)->assertSessionHas('status');

        $this->assertSame(['visits' => 10], $this->targets($jkt->id));
        $this->assertSame([], $this->targets($sby->id));
    }

    public function test_copy_fills_empty_targets_and_only_overwrites_when_asked(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->seedTarget($a->id, '2026-10', 'visits', 20);
        $this->seedTarget($a->id, '2026-10', 'revenue', 500);
        $this->seedTarget($b->id, '2026-10', 'visits', 8);
        $this->seedTarget($a->id, '2026-11', 'visits', 99);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('targets.copy'), ['month' => '2026-11'])->assertSessionHas('status', '2 target disalin dari Oktober 2026.');
        $this->assertEqualsCanonicalizing(['visits' => 99, 'revenue' => 500], $this->targets($a->id));
        $this->assertSame(99, $this->targets($a->id)['visits']);
        $this->assertSame(['visits' => 8], $this->targets($b->id));

        $this->post(route('targets.copy'), ['month' => '2026-11', 'overwrite' => '1'])->assertSessionHas('status');
        $this->assertSame(20, $this->targets($a->id)['visits']);
    }

    public function test_copy_reports_nothing_to_copy_and_checks_permission(): void
    {
        $a = $this->sales();
        $this->actingAs($this->admin())->post(route('targets.copy'), ['month' => '2026-11'])->assertSessionHasErrors('month');

        $this->seedTarget($a->id, '2026-10', 'visits', 5);
        $this->actingAs($a)->post(route('targets.copy'), ['month' => '2026-11'])->assertForbidden();
        $this->actingAs($this->admin())->post(route('targets.copy'), ['month' => '2026-11']);
        $this->post(route('targets.copy'), ['month' => '2026-11'])->assertSessionHasErrors('month');
        $this->post(route('targets.copy'), ['month' => 'november'])->assertSessionHasErrors('month');
    }

    public function test_page_warns_about_targets_over_30_percent_above_last_months_actual(): void
    {
        $a = $this->sales();
        $this->opp($a, 'won', 100_000_000, now()->setDate(2026, 10, 10));
        $this->seedTarget($a->id, '2026-11', 'revenue', 140_000_000);
        $b = $this->sales();
        $this->opp($b, 'won', 100_000_000, now()->setDate(2026, 10, 10));
        $this->seedTarget($b->id, '2026-11', 'revenue', 120_000_000);

        $response = $this->actingAs($this->admin())->get(route('targets.index', ['month' => '2026-11']))->assertOk()
            ->assertSee('Perlu dicek')->assertSee('Bagi target perusahaan')->assertSee('Salin dari Oktober');

        $this->assertCount(1, $response->viewData('warnings'));
        $this->assertSame($a->name, $response->viewData('warnings')[0]['who']);

        $this->actingAs($a)->get(route('targets.index', ['month' => '2026-11']))->assertOk()->assertDontSee('Bagi target perusahaan');
    }

    public function test_page_shows_pace_branch_filter_average_and_next_month_shortcut(): void
    {
        $jkt = $this->sales('BGT', 'JKT');
        $sby = $this->sales('BGT', 'SBY');
        $this->travelTo(now()->setDate(2026, 11, 15)->setTime(10, 0));
        foreach (['revenue', 'visits', 'quotations', 'new_customers'] as $m) {
            $this->inCompany('BGT', fn () => (new Target(['user_id' => $jkt->id, 'month' => '2026-11-01', 'metric' => $m, 'value' => 10]))->save());
        }

        $r = $this->actingAs($this->admin())->get(route('targets.index', ['month' => '2026-11']))->assertOk()
            ->assertSee('Hari ke-15 dari 30')->assertSee('laju ideal 50%')->assertSee('Atur target bulan depan')->assertSee('Semua cabang')->assertSee('Rata-rata');
        $this->assertSame(50, $r->viewData('pace'));

        $filtered = $this->get(route('targets.index', ['month' => '2026-11', 'branch_id' => $this->branchOf('BGT', 'SBY')->id]))->assertOk();
        $this->assertSame([$sby->id], $filtered->viewData('sales')->pluck('id')->all());

        // Bulan lalu = 100%, bulan depan = 0%.
        $this->assertSame(100, $this->get(route('targets.index', ['month' => '2026-10']))->viewData('pace'));
        $this->assertSame(0, $this->get(route('targets.index', ['month' => '2026-12']))->viewData('pace'));
    }
}
