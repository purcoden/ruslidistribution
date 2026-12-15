<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;

class LandedCostLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'amount_aud' => 'decimal:2', 'exchange_rate' => 'decimal:6'];
    }

    public function typeLabel(): string
    {
        return LandedCost::TYPES[$this->type] ?? $this->type;
    }
}
