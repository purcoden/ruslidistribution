<?php

namespace App\Modules\Messenger\Support;

use RuntimeException;

final class MessengerRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
