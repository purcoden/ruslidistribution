<?php

namespace Tests\Feature\Quotations;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Quotations\Actions\SaveQuotation;
use App\Modules\Quotations\Models\Quotation;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

abstract class QuotationTestCase extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    protected function sales(string $company = 'BGT', string $branch = 'JKT'): User
    {
        return $this->userWith([$company => [Role::Sales, $branch]]);
    }

    protected function supervisor(string $company = 'BGT', string $branch = 'JKT'): User
    {
        return $this->userWith([$company => [Role::Supervisor, $branch]]);
    }

    protected function manager(string $company = 'BGT'): User
    {
        return $this->userWith([$company => Role::Manager]);
    }

    protected function customerFor(User $owner, string $company = 'BGT', array $attributes = []): Customer
    {
        return $this->inCompany($company, fn () => Customer::factory()->create($attributes + [
            'owner_id' => $owner->id,
            'branch_id' => $this->branchOf($company, 'JKT')->id,
        ]));
    }

    /**
     * Item default: 1 x Rp 10.000.000 dengan biaya Rp 7.000.000 => margin 30% (batas BGT 10%).
     *
     * @return array<string, mixed>
     */
    protected function payload(Customer $customer, array $override = []): array
    {
        return $override + [
            'customer_id' => $customer->id,
            'title' => 'FCL Jakarta - Surabaya',
            'valid_until' => now()->addDays(10)->format('Y-m-d'),
            'tax_rate' => 11,
            'discount' => 0,
            'terms' => 'Pembayaran 14 hari.',
            'items' => [['description' => 'Ocean freight 40HC', 'unit' => 'cntr', 'qty' => 1, 'unit_price' => '10.000.000', 'unit_cost' => '7.000.000']],
        ];
    }

    /** @param array<string, mixed> $override */
    protected function quotationFor(User $owner, ?Customer $customer = null, array $override = [], string $company = 'BGT'): Quotation
    {
        $customer ??= $this->customerFor($owner, $company);

        return $this->inCompany($company, fn () => app(SaveQuotation::class)->handle($owner, $customer, $this->normalise($this->payload($customer, $override))));
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    private function normalise(array $payload): array
    {
        $payload['items'] = array_map(fn ($i) => array_replace($i, [
            'unit_price' => (int) preg_replace('/\D/', '', (string) $i['unit_price']),
            'unit_cost' => (int) preg_replace('/\D/', '', (string) ($i['unit_cost'] ?? 0)),
        ]), $payload['items']);

        return $payload;
    }

    protected function fresh(Quotation $quotation, string $company = 'BGT'): Quotation
    {
        return $this->inCompany($company, fn () => Quotation::query()->findOrFail($quotation->id));
    }
}
