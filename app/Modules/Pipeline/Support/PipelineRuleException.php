<?php

namespace App\Modules\Pipeline\Support;

use DomainException;

/**
 * Aturan pipeline yang dilanggar. Pesannya aman ditampilkan ke pengguna.
 */
final class PipelineRuleException extends DomainException
{
    public function __construct(string $message, public readonly string $field = 'stage')
    {
        parent::__construct($message);
    }
}
