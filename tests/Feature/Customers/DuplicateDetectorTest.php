<?php

namespace Tests\Feature\Customers;

use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Support\DuplicateDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class DuplicateDetectorTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_it_matches_on_npwp_phone_email_and_name_and_reports_every_reason(): void
    {
        $customer = $this->inCompany('BGT', function () {
            $customer = Customer::factory()->create(['name' => 'PT Samudra Niaga', 'npwp' => '012345678901234']);
            Contact::factory()->create(['customer_id' => $customer->id, 'phone_e164' => '081234567890', 'email' => 'budi@samudra.co.id']);

            return $customer;
        });

        $matches = $this->inCompany('BGT', fn () => app(DuplicateDetector::class)->find([
            'name' => 'Samudra Niaga, PT',
            'npwp' => '01.234.567.8-901.234',
            'phones' => ['+62 812-3456-7890'],
            'emails' => ['BUDI@samudra.co.id'],
        ]));

        $this->assertCount(1, $matches);
        $this->assertSame($customer->id, $matches[0]['customer']->id);
        $this->assertEqualsCanonicalizing(['NPWP sama', 'Nomor telepon sama', 'Email sama', 'Nama sama'], $matches[0]['matched_on']);
    }

    public function test_whatsapp_numbers_count_as_phone_matches(): void
    {
        $this->inCompany('BGT', function () {
            $customer = Customer::factory()->create();
            Contact::factory()->create(['customer_id' => $customer->id, 'phone_e164' => null, 'whatsapp_e164' => '0857 1111 2222']);
        });

        $matches = $this->inCompany('BGT', fn () => app(DuplicateDetector::class)->find(['phones' => ['6285711112222']]));

        $this->assertCount(1, $matches);
    }

    public function test_unrelated_customers_do_not_match_and_empty_input_matches_nothing(): void
    {
        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Lain Sama Sekali']));

        $detector = app(DuplicateDetector::class);

        $this->assertCount(0, $this->inCompany('BGT', fn () => $detector->find(['name' => 'PT Berbeda', 'phones' => ['0899999999'], 'emails' => ['x@y.id']])));
        $this->assertCount(0, $this->inCompany('BGT', fn () => $detector->find([])));
    }

    public function test_matches_stay_inside_the_active_company(): void
    {
        $this->inCompany('BNX', fn () => Customer::factory()->create(['name' => 'PT Milik Binex', 'npwp' => '012345678901234']));

        $matches = $this->inCompany('BGT', fn () => app(DuplicateDetector::class)->find(['name' => 'PT Milik Binex', 'npwp' => '012345678901234']));

        $this->assertCount(0, $matches);
    }

    public function test_the_customer_being_edited_is_excluded(): void
    {
        $customer = $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Sendiri']));

        $matches = $this->inCompany('BGT', fn () => app(DuplicateDetector::class)->find(['name' => 'PT Sendiri'], $customer->id));

        $this->assertCount(0, $matches);
    }
}
