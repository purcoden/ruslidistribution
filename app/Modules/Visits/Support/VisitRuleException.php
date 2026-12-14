<?php

namespace App\Modules\Visits\Support;

use RuntimeException;

/**
 * Aturan kunjungan yang dilanggar. Pesannya aman ditampilkan ke pengguna.
 */
final class VisitRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
