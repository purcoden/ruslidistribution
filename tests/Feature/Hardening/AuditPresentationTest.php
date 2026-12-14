<?php

namespace Tests\Feature\Hardening;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Support\AuditPresenter;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class AuditPresentationTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function log(string $action, ?array $old, ?array $new): AuditLog
    {
        return $this->inCompany('BGT', function () use ($action, $old, $new): AuditLog {
            $l = new AuditLog;
            $l->forceFill(['company_id' => $this->company('BGT')->id, 'action' => $action, 'auditable_type' => 'App\\Modules\\Pipeline\\Models\\Opportunity', 'auditable_id' => 24, 'old_values' => $old, 'new_values' => $new, 'ip_address' => '127.0.0.1'])->save();

            return $l;
        });
    }

    public function test_created_rows_list_readable_fields_and_hide_technical_columns(): void
    {
        $log = $this->log('created', null, ['id' => 24, 'company_id' => 1, 'created_at' => '2026-11-15 04:59:32', 'title' => 'Pengiriman rutin', 'est_value_idr' => 260000000, 'service_types' => '["ocean_fcl"]', 'owner_id' => 11]);

        $rows = collect(AuditPresenter::changes($log))->keyBy('field');

        $this->assertSame(['Judul', 'Nilai estimasi', 'Layanan', 'Pemilik (ID)'], $rows->keys()->all());
        $this->assertSame('Rp 260.000.000', $rows['Nilai estimasi']['after']);
        $this->assertSame('ocean_fcl', $rows['Layanan']['after']);
        $this->assertSame('—', $rows['Judul']['before']);
    }

    public function test_updated_rows_only_show_what_changed(): void
    {
        $log = $this->log('updated', ['stage' => 'new', 'title' => 'Sama', 'est_value_idr' => 0], ['stage' => 'won', 'title' => 'Sama', 'est_value_idr' => 5000000]);

        $rows = AuditPresenter::changes($log);

        $this->assertSame(['Tahap', 'Nilai estimasi'], array_column($rows, 'field'));
        $this->assertSame('new', $rows[0]['before']);
        $this->assertSame('Rp 5.000.000', $rows[1]['after']);
        $this->assertSame('Dibuat', AuditPresenter::action('created'));
        $this->assertSame('Opportunity', AuditPresenter::object('App\\Modules\\Pipeline\\Models\\Opportunity'));
        $this->assertSame('Ya', AuditPresenter::format('is_primary', 1));
        $this->assertSame('15/11/2026 04:59', AuditPresenter::format('x', '2026-11-15 04:59:32'));
        $this->assertSame('a: 1, b: x', AuditPresenter::format('x', ['a' => 1, 'b' => 'x']));
    }

    public function test_page_is_a_numbered_table_with_a_readable_detail_instead_of_json(): void
    {
        $this->log('updated', ['stage' => 'new'], ['stage' => 'won']);
        $admin = $this->userWith(['BGT' => Role::AdminGroup]);

        $this->actingAs($admin)->get(route('audit.index'))->assertOk()
            ->assertSee('No.')->assertSee('Waktu')->assertSee('Pengguna')->assertSee('Rincian')->assertSee('Diubah')->assertSee('Opportunity')->assertSee('Lihat 1 perubahan')
            ->assertSee('Tahap')->assertSee('Sebelum')->assertSee('Sesudah')->assertDontSee('JSON_', false)->assertDontSee('"stage":', false);
    }
}
