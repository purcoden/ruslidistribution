<?php

namespace Tests\Feature\Analytics;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Models\LostReason;
use App\Modules\Pipeline\Models\Opportunity;
use App\Support\Enums\Role;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

abstract class AnalyticsTestCase extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->travelTo(now()->setDate(2026, 11, 15)->setTime(10, 0));
    }

    protected function sales(string $company = 'BGT', string $branch = 'JKT'): User
    {
        return $this->userWith([$company => [Role::Sales, $branch]]);
    }

    protected function supervisor(string $branch = 'JKT'): User
    {
        return $this->userWith(['BGT' => [Role::Supervisor, $branch]]);
    }

    protected function manager(?string $branch = null): User
    {
        return $this->userWith(['BGT' => $branch ? [Role::Manager, $branch] : Role::Manager]);
    }

    protected function admin(): User
    {
        return $this->userWith(['BGT' => Role::AdminGroup]);
    }

    protected function customerFor(User $owner, array $attributes = [], string $company = 'BGT'): Customer
    {
        return $this->inCompany($company, fn () => Customer::factory()->create($attributes + ['owner_id' => $owner->id, 'branch_id' => $this->branchOf($company, 'JKT')->id]));
    }

    /**
     * Opportunity dengan tahap, nilai, dan tanggal yang ditentukan langsung (di luar aturan pipeline).
     *
     * @param  array<string, mixed>  $extra
     */
    protected function opp(User $owner, string $stage, int $value, ?CarbonInterface $closedAt = null, array $extra = [], string $company = 'BGT'): Opportunity
    {
        return $this->inCompany($company, function () use ($owner, $stage, $value, $closedAt, $extra, $company): Opportunity {
            $customer = Customer::factory()->create(['owner_id' => $owner->id, 'branch_id' => $this->branchOf($company, 'JKT')->id]);
            $opp = Opportunity::factory()->create(['customer_id' => $customer->id, 'owner_id' => $owner->id, 'branch_id' => $customer->branch_id, 'est_value_idr' => $value]);
            $opp->forceFill(['stage' => $stage, 'closed_at' => $closedAt] + $extra)->save();

            return $opp;
        });
    }

    protected function reason(string $name): int
    {
        return $this->inCompany('BGT', fn () => LostReason::query()->where('name', $name)->value('id') ?? LostReason::query()->first()->id);
    }
}
