<?php

namespace App\Modules\Audit\Models;

use App\Models\User;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Jejak perubahan data. Baris yang sudah ditulis tidak bisa diubah atau dihapus,
 * termasuk oleh Admin Group.
 */
class AuditLog extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Audit log tidak boleh diubah.');
        });

        static::deleting(function (): never {
            throw new LogicException('Audit log tidak boleh dihapus.');
        });
    }

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo()->withoutGlobalScopes();
    }
}
