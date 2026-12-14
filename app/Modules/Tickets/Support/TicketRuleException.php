<?php

namespace App\Modules\Tickets\Support;

use RuntimeException;

final class TicketRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
