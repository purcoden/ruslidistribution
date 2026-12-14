<?php

namespace App\Modules\Visits\Models;

use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan lokasi yang tidak bisa diubah: setiap percobaan check-in/out tersimpan, termasuk yang ditolak.
 */
#[Fillable(['visit_id', 'user_id', 'kind', 'accepted', 'lat', 'lng', 'accuracy_m', 'distance_m', 'device_id', 'ip', 'user_agent', 'client_time', 'server_time', 'photo_path'])]
class GpsLog extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'accepted' => 'boolean',
            'lat' => 'float',
            'lng' => 'float',
            'client_time' => 'datetime',
            'server_time' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Catatan GPS tidak boleh diubah.'));
        static::deleting(fn () => throw new \LogicException('Catatan GPS tidak boleh dihapus.'));
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
