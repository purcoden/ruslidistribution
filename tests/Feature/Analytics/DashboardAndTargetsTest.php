<?php

namespace Tests\Feature\Analytics;

use App\Modules\Analytics\Models\Target;
use App\Modules\Analytics\Support\Metrics;
use App\Modules\Analytics\Support\Period;
use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Visits\Models\Visit;
use App\Support\Enums\Role;

class DashboardAndTargetsTest extends AnalyticsTestCase
{
    private function seedMonth(): array
    {
        $a = $this->sales();
        $b = $this->sales();
        $inMonth = now()->setDate(2026, 11, 10);

        $this->opp($a, 'won', 100_000_000, $inMonth);
        $this->opp($a, 'won', 50_000_000, $inMonth->copy()->endOfMonth());
        $this->opp($a, 'won', 70_000_000, now()->setDate(2026, 10, 31)->endOfDay());   // bulan lalu
        $this->opp($a, 'lost', 20_000_000, $inMonth, ['lost_reason_id' => $this->reason('Harga')]);
        $this->opp($a, 'negotiation', 30_000_000);
        $this->opp($b, 'won', 40_000_000, $inMonth);
        $this->opp($b, 'contacted', 10_000_000);
        $this->opp($this->sales('BNX'), 'won', 999_000_000, $inMonth, [], 'BNX');          // perusahaan lain

        return [$a, $b];
    }

    public function test_actuals_count_only_wins_inside_the_period_per_owner_and_company(): void
    {
        [$a, $b] = $this->seedMonth();

        $actual = $this->inCompany('BGT', fn () => app(Metrics::class)->actualsByUser($this->manager(), Period::month('2026-11')));

        $this->assertSame(150_000_000, $actual[$a->id]['revenue']);
        $this->assertSame(40_000_000, $actual[$b->id]['revenue']);
        $this->assertArrayNotHasKey('999000000', array_map('strval', array_column($actual, 'revenue')));
    }

    public function test_visits_quotations_and_new_customers_feed_the_actuals(): void
    {
        $a = $this->sales();
        $customer = $this->customerFor($a);
        $this->inCompany('BGT', function () use ($a, $customer): void {
            $mk = fn (array $s) => Visit::factory()->create(['customer_id' => $customer->id, 'user_id' => $a->id, 'branch_id' => $customer->branch_id])->forceFill($s)->save();
            $mk(['status' => 'done', 'checked_out_at' => now()->subDay()]);
            $mk(['status' => 'done', 'review' => 'rejected', 'checked_out_at' => now()->subDay()]);
            $mk(['status' => 'planned']);
            Quotation::factory()->create(['customer_id' => $customer->id, 'owner_id' => $a->id])->forceFill(['sent_at' => now()->subDay(), 'status' => 'sent'])->save();
            Quotation::factory()->create(['customer_id' => $customer->id, 'owner_id' => $a->id]);
        });

        $row = $this->inCompany('BGT', fn () => app(Metrics::class)->actualsByUser($a, Period::month('2026-11')))[$a->id];

        $this->assertSame(1, $row['visits']);
        $this->assertSame(1, $row['quotations']);
        $this->assertSame(1, $row['new_customers']);
    }

    public function test_sales_only_sees_own_numbers_on_the_dashboard_while_manager_sees_all(): void
    {
        [$a, $b] = $this->seedMonth();

        $this->actingAs($a)->get(route('dashboard', ['month' => '2026-11']))->assertOk()
            ->assertSee('Rp 150.000.000')->assertDontSee('Kinerja sales bulan ini')->assertSee('2 won dari 3 closed');
        $this->actingAs($b)->get(route('dashboard', ['month' => '2026-11']))->assertSee('Rp 40.000.000')->assertDontSee('Rp 150.000.000');

        $this->actingAs($this->manager())->get(route('dashboard', ['month' => '2026-11']))->assertOk()
            ->assertSee('Rp 190.000.000')->assertSee('Kinerja sales bulan ini')->assertSee($a->name)->assertSee($b->name)->assertDontSee('999.000.000');
    }

    public function test_dashboard_shows_win_rate_pipeline_funnel_trend_and_target_progress(): void
    {
        [$a] = $this->seedMonth();
        $this->inCompany('BGT', fn () => Target::query()->create(['user_id' => $a->id, 'month' => '2026-11-01', 'metric' => 'revenue', 'value' => 300_000_000]));

        $this->actingAs($a)->get(route('dashboard', ['month' => '2026-11']))
            ->assertSee('50% dari target')->assertSee('Negotiation')->assertSee('Pipeline per tahap')->assertSee('Revenue Pipeline')
            ->assertSee('Rp 30 jt')->assertSee('Kunjungan sales per hari');
    }

    public function test_dashboard_month_navigation_and_invalid_month(): void
    {
        $m = $this->manager();

        $this->actingAs($m)->get(route('dashboard', ['month' => '2026-10']))->assertOk()->assertSee('Oktober 2026');
        $this->actingAs($m)->get(route('dashboard', ['month' => '2026-99']))->assertSessionHasErrors('month');
        $this->actingAs($m)->get(route('dashboard'))->assertOk()->assertSee('November 2026');
    }

    public function test_trend_returns_six_months_oldest_first(): void
    {
        $this->seedMonth();

        $trend = $this->inCompany('BGT', fn () => app(Metrics::class)->trend($this->manager()));

        $this->assertCount(6, $trend);
        $this->assertSame('2026-06', $trend[0]['month']->format('Y-m'));
        $this->assertSame(70_000_000, $trend[4]['revenue']);
        $this->assertSame(190_000_000, $trend[5]['revenue']);
    }

    // ---- Target ----

    public function test_admin_sets_targets_and_zero_removes_them(): void
    {
        $a = $this->sales();
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('targets.update'), ['month' => '2026-11', 'targets' => [$a->id => ['revenue' => '500.000.000', 'visits' => '20', 'quotations' => '', 'ngawur' => '5']]])->assertRedirect(route('targets.index', ['month' => '2026-11']));

        $rows = $this->inCompany('BGT', fn () => Target::query()->where('user_id', $a->id)->get()->mapWithKeys(fn ($t) => [$t->metric->value => $t->value]));
        $this->assertSame(['revenue' => 500_000_000, 'visits' => 20], $rows->all());

        $this->put(route('targets.update'), ['month' => '2026-11', 'targets' => [$a->id => ['revenue' => '0', 'visits' => '25']]]);
        $rows = $this->inCompany('BGT', fn () => Target::query()->where('user_id', $a->id)->get()->mapWithKeys(fn ($t) => [$t->metric->value => $t->value]));
        $this->assertSame(['visits' => 25], $rows->all());
    }

    public function test_only_users_with_update_permission_and_branch_access_can_set_targets(): void
    {
        $jkt = $this->sales('BGT', 'JKT');
        $sby = $this->sales('BGT', 'SBY');
        $payload = ['month' => '2026-11', 'targets' => [$jkt->id => ['visits' => '10'], $sby->id => ['visits' => '99']]];

        $this->actingAs($jkt)->put(route('targets.update'), $payload)->assertForbidden();
        $this->actingAs($this->supervisor())->put(route('targets.update'), $payload)->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->put(route('targets.update'), $payload)->assertForbidden();

        $this->actingAs($this->manager('JKT'))->put(route('targets.update'), $payload)->assertRedirect();
        $saved = $this->inCompany('BGT', fn () => Target::query()->pluck('value', 'user_id'));
        $this->assertSame([$jkt->id => 10], $saved->all());   // sales cabang lain diabaikan
    }

    public function test_targets_of_people_outside_the_company_or_non_sales_are_ignored_and_input_is_validated(): void
    {
        $other = $this->sales('BNX');
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->put(route('targets.update'), ['month' => '2026-11', 'targets' => [$other->id => ['visits' => '10'], $admin->id => ['visits' => '10']]])->assertRedirect();
        $this->assertSame(0, Target::query()->withoutGlobalScopes()->count());

        $this->put(route('targets.update'), ['month' => 'bukan-bulan', 'targets' => []])->assertSessionHasErrors(['month', 'targets']);
    }

    public function test_targets_page_visibility_by_role(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->opp($a, 'won', 10_000_000, now()->setDate(2026, 11, 3));

        $this->actingAs($a)->get(route('targets.index', ['month' => '2026-11']))->assertOk()->assertSee($a->name)->assertDontSee($b->name)->assertDontSee('Simpan target');
        $this->actingAs($this->manager())->get(route('targets.index', ['month' => '2026-11']))->assertOk()->assertSee($a->name)->assertSee($b->name)->assertSee('Simpan target');
        $this->actingAs($this->supervisor())->get(route('targets.index'))->assertOk()->assertDontSee('Simpan target');
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->get(route('targets.index'))->assertOk()->assertDontSee('Simpan target');
        $this->get(route('targets.index', ['month' => '2026-13']))->assertSessionHasErrors('month');
    }

    public function test_targets_are_company_scoped(): void
    {
        $bnx = $this->sales('BNX');
        $this->inCompany('BNX', fn () => Target::query()->create(['user_id' => $bnx->id, 'month' => '2026-11-01', 'metric' => 'visits', 'value' => 77]));

        $this->assertSame(0, $this->inCompany('BGT', fn () => Target::query()->count()));
        $this->actingAs($this->admin())->get(route('targets.index', ['month' => '2026-11']))->assertDontSee($bnx->name);
    }

    public function test_guests_are_redirected_from_analytics_pages(): void
    {
        foreach (['dashboard', 'targets.index', 'analytics.win-loss', 'retention.index', 'reports.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
    }

    public function test_dashboard_branch_filter_narrows_every_number_and_company_picker_lists_memberships(): void
    {
        $jkt = $this->sales('BGT', 'JKT');
        $sby = $this->sales('BGT', 'SBY');
        $this->opp($jkt, 'new', 1_000, null, ['title' => 'Lead Jakarta']);
        $this->inCompany('BGT', function () use ($sby): void {
            $customer = Customer::factory()->create(['owner_id' => $sby->id, 'branch_id' => $this->branchOf('BGT', 'SBY')->id]);
            Opportunity::factory()->count(2)->create(['customer_id' => $customer->id, 'owner_id' => $sby->id, 'branch_id' => $customer->branch_id]);
        });

        $admin = $this->userWith(['BGT' => Role::AdminGroup, 'BNX' => Role::AdminGroup]);
        $sbyId = $this->branchOf('BGT', 'SBY')->id;

        // Tanpa filter: semua cabang (3 lead). Dengan filter cabang: hanya cabang itu.
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertViewHas('kpis', fn ($k) => $k['total_leads'] === 3)
            ->assertSee('Semua cabang')->assertSee('name="company_id"', false);
        $this->get(route('dashboard', ['branch' => $sbyId]))->assertOk()->assertViewHas('kpis', fn ($k) => $k['total_leads'] === 2)->assertViewHas('branchId', $sbyId);
        $this->get(route('dashboard', ['branch' => $this->branchOf('BGT', 'JKT')->id]))->assertViewHas('kpis', fn ($k) => $k['total_leads'] === 1);

        // Cabang perusahaan lain atau tidak dikenal ditolak.
        $this->get(route('dashboard', ['branch' => $this->branchOf('BNX', 'JKT')->id]))->assertSessionHasErrors('branch');
        $this->get(route('dashboard', ['branch' => 999999]))->assertSessionHasErrors('branch');
    }
}
