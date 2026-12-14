<?php

namespace App\Modules\Campaigns\Models;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['wa_number_id', 'direction', 'sent_by', 'customer_id', 'contact_id', 'from_e164', 'body', 'wa_message_id', 'received_at'])]
class WaMessage extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'handled_at' => 'datetime'];
    }

    public function isInbound(): bool
    {
        return $this->direction === 'in';
    }

    public function waNumber(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
