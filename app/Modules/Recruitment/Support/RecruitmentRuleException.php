<?php

namespace App\Modules\Recruitment\Support;

use RuntimeException;

/** Pelanggaran aturan rekrutmen yang pesannya aman ditampilkan ke pengguna atau pelamar. */
final class RecruitmentRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
