<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Visits\Models\Visit;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenants;
use Tests\Concerns\MakesPhotos;
use Tests\TestCase;

abstract class VisitTestCase extends TestCase
{
    use BuildsTenants, MakesPhotos, RefreshDatabase;

    /** Titik customer (Jakarta). */
    protected const LAT = -6.2000000;

    protected const LNG = 106.8166660;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        Storage::fake('local');
    }

    protected function sales(string $company = 'BGT', string $branch = 'JKT'): User
    {
        return $this->userWith([$company => [Role::Sales, $branch]]);
    }

    protected function supervisor(string $company = 'BGT', string $branch = 'JKT'): User
    {
        return $this->userWith([$company => [Role::Supervisor, $branch]]);
    }

    protected function customerFor(User $owner, string $company = 'BGT', array $attributes = []): Customer
    {
        return $this->inCompany($company, fn () => Customer::factory()->create($attributes + [
            'owner_id' => $owner->id,
            'branch_id' => $this->branchOf($company, 'JKT')->id,
            'lat' => self::LAT,
            'lng' => self::LNG,
        ]));
    }

    protected function visitFor(User $sales, ?Customer $customer = null, array $attributes = [], string $company = 'BGT'): Visit
    {
        $customer ??= $this->customerFor($sales, $company);

        return $this->inCompany($company, fn () => Visit::factory()->create($attributes + [
            'customer_id' => $customer->id,
            'user_id' => $sales->id,
            'branch_id' => $customer->branch_id,
        ]));
    }

    /** @return array<string, mixed> */
    protected function gps(array $override = []): array
    {
        return $override + [
            'lat' => self::LAT,
            'lng' => self::LNG,
            'accuracy_m' => 15,
            'client_time' => now()->toIso8601String(),
            'device_id' => 'device-1',
        ];
    }

    protected function checkIn(User $user, Visit $visit, array $gps = [], $photo = null)
    {
        $this->actingAs($user);

        return $this->postJson(route('visits.check-in.store', $visit), $this->gps($gps) + ['photo' => $photo ?? $this->photo()]);
    }

    /** @return array<string, mixed> */
    protected function report(array $override = []): array
    {
        return $override + ['outcome' => 'interested', 'summary' => 'Bertemu manajer logistik, tertarik layanan FCL.', 'services' => ['ocean_fcl']];
    }

    protected function checkOut(User $user, Visit $visit, array $gps = [], array $report = [])
    {
        $this->actingAs($user);

        return $this->postJson(route('visits.check-out.store', $visit), $this->gps($gps) + $this->report($report));
    }

    protected function fresh(Visit $visit, string $company = 'BGT'): Visit
    {
        return $this->inCompany($company, fn () => Visit::query()->findOrFail($visit->id));
    }
}
