<?php

namespace Tests\Feature\Audit;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Models\Branch;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_changes_to_a_company_are_recorded_with_old_and_new_values(): void
    {
        $user = $this->userWith(['BGT' => Role::Manager]);
        $company = $this->company('BGT');

        $this->actingAs($user);
        $company->update(['min_margin_pct' => 15]);

        $log = $this->context()->using($company, fn () => AuditLog::query()->where('action', 'updated')->latest('id')->firstOrFail());

        $this->assertSame($user->id, $log->user_id);
        $this->assertEquals(['min_margin_pct' => '10.00'], $log->old_values);
        $this->assertEquals(['min_margin_pct' => '15.00'], $log->new_values);
    }

    public function test_branch_changes_are_recorded_under_the_owning_company(): void
    {
        $this->context()->using($this->company('BNX'), function () {
            Branch::query()->where('code', 'SBY')->firstOrFail()->update(['active' => false]);
        });

        $inBnx = $this->context()->using($this->company('BNX'), fn () => AuditLog::query()->where('auditable_type', (new Branch)->getMorphClass())->where('action', 'updated')->count());
        $inBgt = $this->context()->using($this->company('BGT'), fn () => AuditLog::query()->where('action', 'updated')->count());

        $this->assertSame(1, $inBnx);
        $this->assertSame(0, $inBgt);
    }

    public function test_audit_logs_cannot_be_edited(): void
    {
        $log = $this->context()->unscoped(fn () => AuditLog::query()->firstOrFail());

        $this->expectException(LogicException::class);

        $log->update(['action' => 'dihapus']);
    }

    public function test_audit_logs_cannot_be_deleted(): void
    {
        $log = $this->context()->unscoped(fn () => AuditLog::query()->firstOrFail());

        $this->expectException(LogicException::class);

        $log->delete();
    }

    public function test_secret_columns_are_never_written(): void
    {
        $user = $this->userWith(['BGT' => Role::Sales]);

        $secrets = $this->context()->unscoped(fn () => AuditLog::query()->get()->flatMap(fn ($log) => array_keys((array) $log->new_values)));

        $this->assertNotContains('password', $secrets);
        $this->assertNotNull($user);
    }
}
