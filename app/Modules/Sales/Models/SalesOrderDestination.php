<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person and place an order is delivered to. A copy taken with the order: later changes to the
 * customer's saved addresses don't move it.
 */
class SalesOrderDestination extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['delivery_fee' => 'decimal:2', 'delivery_gst' => 'decimal:2'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class, 'destination_id')->orderBy('sort');
    }

    public function place(): string
    {
        return "{$this->suburb} {$this->state} {$this->postcode}";
    }

    public function oneLine(): string
    {
        return "{$this->address_line}, {$this->place()}";
    }

    /** Phone and email, whichever there are. */
    public function contact(): string
    {
        return implode(' · ', array_filter([$this->phone, $this->email]));
    }
}
