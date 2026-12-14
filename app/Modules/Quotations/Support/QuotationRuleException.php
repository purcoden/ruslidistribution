<?php

namespace App\Modules\Quotations\Support;

use RuntimeException;

final class QuotationRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
