<?php

namespace App\Modules\Customers\Models;

use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'label', 'recipient', 'phone', 'email', 'address_line', 'suburb', 'state', 'postcode', 'instructions', 'is_default'])]
class CustomerAddress extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function oneLine(): string
    {
        return "{$this->address_line}, {$this->suburb} {$this->state} {$this->postcode}";
    }
}
