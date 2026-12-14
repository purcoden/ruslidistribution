<?php

namespace Tests\Unit;

use App\Modules\Customers\Models\Customer;
use PHPUnit\Framework\TestCase;

class CustomerKeysTest extends TestCase
{
    public function test_name_key_ignores_legal_form_and_punctuation(): void
    {
        $this->assertSame(Customer::makeNameKey('PT. Samudra Niaga Lestari'), Customer::makeNameKey('Samudra Niaga Lestari, PT'));
        $this->assertSame(Customer::makeNameKey('CV Tirta Agung'), Customer::makeNameKey('tirta  agung'));
    }

    public function test_name_key_keeps_distinct_names_apart(): void
    {
        $this->assertNotSame(Customer::makeNameKey('PT Samudra Niaga'), Customer::makeNameKey('PT Samudra Niaga Lestari'));
    }

    public function test_name_key_never_ends_up_empty(): void
    {
        $this->assertNotSame('', Customer::makeNameKey('PT'));
    }

    public function test_npwp_is_reduced_to_digits(): void
    {
        $this->assertSame('012345678901234', Customer::normalizeNpwp('01.234.567.8-901.234'));
        $this->assertNull(Customer::normalizeNpwp(' - '));
        $this->assertNull(Customer::normalizeNpwp(null));
    }
}
