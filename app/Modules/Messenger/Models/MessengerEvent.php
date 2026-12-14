<?php

namespace App\Modules\Messenger\Models;

use App\Models\User;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan checkpoint (tiba, selesai, gagal, kembali). uuid dibuat perangkat agar sinkronisasi ulang tidak menggandakan. */
#[Fillable(['task_id', 'stop_id', 'user_id', 'uuid', 'type', 'occurred_at', 'synced_at', 'offline', 'lat', 'lng', 'accuracy_m'])]
class MessengerEvent extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'synced_at' => 'datetime', 'offline' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
