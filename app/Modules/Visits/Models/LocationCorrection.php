<?php

namespace App\Modules\Visits\Models;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_id', 'requested_by', 'lat', 'lng', 'note'])]
class LocationCorrection extends Model
{
    use BelongsToCompany;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'decided_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
