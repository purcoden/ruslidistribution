<?php

namespace App\Modules\Sales\Support;

use App\Modules\Customers\Models\CustomerProfile;

/**
 * Money a customer owes on issued invoices. Invoices arrive with the invoicing stage; until then nothing is owed.
 */
final class Receivables
{
    public static function owed(CustomerProfile $profile): float
    {
        return 0.0;
    }

    public static function overdue(CustomerProfile $profile): float
    {
        return 0.0;
    }
}
