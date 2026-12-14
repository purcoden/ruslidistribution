<?php

namespace App\Modules\Quotations\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Customers\Models\Customer;
use App\Support\Casts\CurrencyCast;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\RateInquiryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['branch_id', 'customer_id', 'opportunity_id', 'requested_by', 'service_type', 'origin', 'destination', 'cargo', 'volume', 'ready_on', 'notes'])]
class RateInquiry extends Model
{
    use Auditable, BelongsToCompany;

    protected $attributes = ['status' => 'open', 'currency' => 'IDR'];

    protected function casts(): array
    {
        return [
            'status' => RateInquiryStatus::class,
            'currency' => CurrencyCast::class,
            'ready_on' => 'date',
            'valid_until' => 'date',
            'answered_at' => 'datetime',
            'answer_cost' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function routeLabel(): string
    {
        return $this->origin.' → '.$this->destination;
    }
}
