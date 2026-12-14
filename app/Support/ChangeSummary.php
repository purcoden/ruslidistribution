<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;

final class ChangeSummary
{
    /**
     * Unsaved changes in plain English, e.g. "ABN ‘—’ → ‘51 824 753 556’". Call before save().
     *
     * @param  array<string, string>  $labels  attribute => label; unlisted attributes are left out
     * @param  array<string, Closure(mixed): string>  $formats  attribute => how to show a value
     * @return list<string>
     */
    public static function of(Model $model, array $labels, array $formats = []): array
    {
        $lines = [];

        foreach (array_keys($model->getDirty()) as $field) {
            if (! isset($labels[$field])) {
                continue;
            }

            $show = $formats[$field] ?? fn (mixed $value): string => filled($value) ? (string) $value : '—';
            $lines[] = "{$labels[$field]} ‘{$show($model->getOriginal($field))}’ → ‘{$show($model->getAttribute($field))}’";
        }

        return $lines;
    }

    public static function yesNo(mixed $value): string
    {
        return $value ? 'yes' : 'no';
    }
}
