<?php

namespace App\Modules\Campaigns\Support;

use RuntimeException;

final class CampaignRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
