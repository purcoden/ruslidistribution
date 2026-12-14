<?php

namespace App\Modules\Pipeline\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'active'])]
class LostReason extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
