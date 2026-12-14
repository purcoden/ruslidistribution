<?php

namespace Tests\Feature\Analytics;

use App\Modules\Analytics\Support\RetentionScanner;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\Role;
use Tests\Concerns\ReadsXlsx;

class ReportsRetentionWinLossTest extends AnalyticsTestCase
{
    use ReadsXlsx;

    // ---- Win / Loss ----

    public function test_win_loss_breakdown_reasons_cycle_and_sales(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $closed = now()->setDate(2026, 11, 10);
        $this->opp($a, 'won', 100_000_000, $closed, ['created_at' => $closed->copy()->subDays(10)]);
        $this->opp($a, 'won', 50_000_000, $closed, ['created_at' => $closed->copy()->subDays(20)]);
        $this->opp($b, 'lost', 30_000_000, $closed, ['lost_reason_id' => $this->reason('Harga')]);
        $this->opp($b, 'lost', 10_000_000, $closed, ['lost_reason_id' => $this->reason('Harga')]);
        $this->opp($b, 'won', 5_000_000, now()->setDate(2026, 9, 1));   // di luar periode

        $res = $this->actingAs($this->manager())->get(route('analytics.win-loss', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk();

        $res->assertSee('50%')->assertSee('15 hari')->assertSee('Rp 75.000.000')->assertSee('Harga')->assertSee('Rp 40.000.000')
            ->assertSee($a->name)->assertSee($b->name);
    }

    public function test_win_loss_is_scoped_to_the_viewer_and_permission_protected(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->opp($b, 'won', 12_345_000, now()->setDate(2026, 11, 10));

        $this->actingAs($a)->get(route('analytics.win-loss', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertForbidden();
        $this->actingAs($this->supervisor())->get(route('analytics.win-loss'))->assertOk();
        $this->actingAs($this->supervisor())->get(route('analytics.win-loss', ['from' => 'x']))->assertSessionHasErrors('from');
    }

    // ---- Retention ----

    public function test_retention_lists_contracts_ending_and_dormant_customers_scoped_to_the_viewer(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->customerFor($a, ['name' => 'PT Kontrak Segera', 'contract_ends_on' => now()->addDays(20)]);
        $this->customerFor($a, ['name' => 'PT Kontrak Jauh', 'contract_ends_on' => now()->addDays(200)]);
        $this->customerFor($a, ['name' => 'PT Lama Diam', 'status' => 'active', 'last_order_on' => now()->subDays(120)]);
        $this->customerFor($a, ['name' => 'PT Baru Order', 'status' => 'active', 'last_order_on' => now()->subDays(10)]);
        $this->customerFor($b, ['name' => 'PT Milik B Diam', 'status' => 'active', 'last_order_on' => now()->subDays(200)]);

        $this->actingAs($a)->get(route('retention.index'))->assertOk()
            ->assertSee('PT Kontrak Segera')->assertSee('PT Lama Diam')->assertDontSee('PT Kontrak Jauh')->assertDontSee('PT Baru Order')->assertDontSee('PT Milik B Diam');
        $this->actingAs($this->manager())->get(route('retention.index'))->assertSee('PT Milik B Diam');
    }

    public function test_retention_task_is_created_once_for_the_owner(): void
    {
        $a = $this->sales();
        $c = $this->customerFor($a, ['name' => 'PT Lama Diam', 'status' => 'active', 'last_order_on' => now()->subDays(120)]);

        $this->actingAs($a)->post(route('retention.task', $c))->assertSessionHas('status', 'Task follow-up dibuat.');
        $this->post(route('retention.task', $c))->assertSessionHasErrors('status');

        $task = $this->inCompany('BGT', fn () => Task::query()->sole());
        $this->assertSame($a->id, $task->assignee_id);
        $this->assertSame('rule:retention', $task->origin);
        $this->assertStringContainsString('lama tidak order', $task->title);

        $other = $this->customerFor($this->sales(), ['name' => 'Milik Orang']);
        $this->actingAs($a)->post(route('retention.task', $other))->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->post(route('retention.task', $c))->assertForbidden();
    }

    public function test_scan_command_creates_tasks_for_every_company_without_duplicates(): void
    {
        $a = $this->sales();
        $o = $this->sales('BNX');
        $this->customerFor($a, ['contract_ends_on' => now()->addDays(10)]);
        $this->customerFor($a, ['status' => 'active', 'last_order_on' => now()->subDays(100)]);
        $this->customerFor($o, ['status' => 'active', 'last_order_on' => now()->subDays(100)], 'BNX');
        $this->customerFor($a, ['owner_id' => null, 'status' => 'active', 'last_order_on' => now()->subDays(100)]);

        $this->artisan('retention:scan')->expectsOutputToContain('3 task retensi dibuat.')->assertSuccessful();
        $this->artisan('retention:scan')->expectsOutputToContain('0 task retensi dibuat.')->assertSuccessful();

        $this->assertSame(2, $this->inCompany('BGT', fn () => Task::query()->count()));
        $this->assertSame(1, $this->inCompany('BNX', fn () => Task::query()->count()));
        $this->assertSame('rule:retention', RetentionScanner::ORIGIN);
    }

    // ---- Laporan ----

    public function test_pipeline_report_exports_scoped_rows_as_xlsx_with_letterhead(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $opp = $this->opp($a, 'won', 25_000_000, now()->setDate(2026, 11, 10), ['title' => '=HYPERLINK("http://jahat")']);
        $this->opp($b, 'new', 1_000, null, ['title' => 'Punya B']);
        $this->opp($this->sales('BNX'), 'new', 1_000, null, ['title' => 'Punya BNX'], 'BNX');

        $res = $this->actingAs($this->manager())->get(route('reports.export', ['report' => 'pipeline', 'from' => '2026-11-01', 'to' => '2026-11-30']));
        $this->assertXlsxDownload($res);
        $rows = $this->xlsxTable($res, 'Customer');
        $this->assertStringContainsString('Laporan Pipeline', collect(array_values($this->xlsxSheets($res))[0])->flatten()->implode('|'));

        $this->assertSame(['Customer', 'Judul', 'Tahap', 'Sales', 'Sumber', 'Nilai (Rp)', 'Dibuat', 'Ditutup', 'Alasan kalah'], $rows[0]);
        $titles = array_column($rows, 1);
        $this->assertContains('=HYPERLINK("http://jahat")', $titles);
        $this->assertContains('Punya B', $titles);
        $this->assertNotContains('Punya BNX', $titles);
        $this->assertNotNull($opp);
    }

    public function test_activity_and_sources_reports(): void
    {
        $a = $this->sales();
        $this->opp($a, 'won', 80_000_000, now()->setDate(2026, 11, 5));
        $m = $this->manager();

        $activity = $this->xlsxTable($this->actingAs($m)->get(route('reports.export', ['report' => 'activity', 'from' => '2026-11-01', 'to' => '2026-11-30'])), 'Sales');
        $row = collect($activity)->firstWhere(0, $a->name);
        $this->assertEquals(80000000, $row[1]);
        $this->assertSame('Interaksi', $activity[0][5]);

        $sources = $this->xlsxTable($this->get(route('reports.export', ['report' => 'sources', 'from' => '2026-11-01', 'to' => '2026-11-30'])), 'Sumber');
        $this->assertSame(['Sumber', 'Lead', 'Won', 'Lost', 'Win rate %', 'Omzet (Rp)'], $sources[0]);
    }

    public function test_export_permission_unknown_report_and_validation(): void
    {
        $a = $this->sales();
        $q = ['from' => '2026-11-01', 'to' => '2026-11-30'];

        $this->actingAs($a)->get(route('reports.index'))->assertOk()->assertDontSee('Unduh Excel')->assertSee('tidak mengunduhnya');
        $this->actingAs($a)->get(route('reports.export', ['report' => 'pipeline'] + $q))->assertForbidden();

        $m = $this->manager();
        $this->actingAs($m)->get(route('reports.index'))->assertSee('Unduh Excel');
        $this->actingAs($m)->get(route('reports.export', ['report' => 'rahasia'] + $q))->assertForbidden();
        $this->actingAs($m)->get(route('reports.export', ['report' => 'pipeline', 'from' => 'x', 'to' => 'y']))->assertSessionHasErrors(['from', 'to']);
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->get(route('reports.export', ['report' => 'pipeline'] + $q))->assertOk();   // Direksi boleh mengekspor
    }
}
