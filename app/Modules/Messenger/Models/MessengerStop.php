<?php

namespace App\Modules\Messenger\Models;

use App\Modules\Customers\Models\Customer;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_id', 'seq', 'name', 'address', 'pic_name', 'pic_phone', 'items', 'note'])]
class MessengerStop extends Model
{
    use BelongsToCompany;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['arrived_at' => 'datetime', 'finished_at' => 'datetime', 'proof_incomplete' => 'boolean'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(MessengerTask::class, 'task_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function statusLabel(): string
    {
        return ['pending' => 'Belum', 'arrived' => 'Tiba', 'done' => 'Selesai', 'failed' => 'Gagal'][$this->status] ?? $this->status;
    }
}
