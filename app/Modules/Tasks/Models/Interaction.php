<?php

namespace App\Modules\Tasks\Models;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\InteractionKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_id', 'opportunity_id', 'user_id', 'kind', 'direction', 'summary', 'occurred_at'])]
class Interaction extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'kind' => InteractionKind::class,
            'occurred_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
