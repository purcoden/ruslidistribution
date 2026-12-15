<?php

namespace App\Rules;

use App\Support\Abn;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidAbn implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Abn::isValid($value)) {
            $fail("This ABN isn't valid. Check the 11 digits against ABN Lookup.");
        }
    }
}
