<?php

namespace App\Modules\Analytics\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\TargetMetric;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'month', 'metric', 'value'])]
class Target extends Model
{
    use Auditable, BelongsToCompany;

    protected function casts(): array
    {
        return ['month' => 'date', 'metric' => TargetMetric::class, 'value' => 'integer'];
    }
}
