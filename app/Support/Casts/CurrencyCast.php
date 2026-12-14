<?php

namespace App\Support\Casts;

use App\Support\Currency;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** Kolom kode mata uang (mis. "USD") menjadi objek Currency dan sebaliknya. */
class CurrencyCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Currency
    {
        return $value === null || $value === '' ? null : Currency::tryFrom((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof Currency ? $value->value : ($value === null || $value === '' ? null : mb_strtoupper((string) $value));
    }
}
