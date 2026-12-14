<?php

namespace App\Modules\Organization\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'lat', 'lng', 'active'])]
class Branch extends Model
{
    use Auditable, BelongsToCompany;

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'active' => 'boolean',
        ];
    }
}
