<?php

namespace App\Modules\Audit\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Jejak aktivitas pengguna (masuk, keluar, setiap aksi tulis, unduhan, akses ditolak).
 * Tidak bisa diubah atau dihapus oleh aplikasi; hanya activity:prune yang membuang yang sudah sangat lama.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Log aktivitas tidak boleh diubah.');
        });
    }

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime', 'status' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
