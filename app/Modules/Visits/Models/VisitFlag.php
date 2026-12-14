<?php

namespace App\Modules\Visits\Models;

use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\FlagRule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['visit_id', 'rule', 'detail'])]
class VisitFlag extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['rule' => FlagRule::class, 'created_at' => 'datetime'];
    }
}
