<?php

namespace App\Modules\Documents\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Customers\Models\Customer;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Berkas milik customer (NPWP, NIB, kontrak, dst.). Isi berkas ada di disk privat dan hanya
 * dilayani lewat rute berotorisasi; path dan hash tidak pernah ditampilkan ke pengguna.
 */
#[Fillable(['customer_id', 'uploaded_by', 'category', 'title', 'original_name', 'path', 'mime', 'size', 'sha256', 'expires_on'])]
class Document extends Model
{
    use Auditable, BelongsToCompany, SoftDeletes;

    /** Kolom yang tidak ikut ke audit log. */
    protected array $auditExclude = ['path', 'sha256'];

    public const CATEGORIES = [
        'npwp' => 'NPWP',
        'nib' => 'NIB / izin usaha',
        'contract' => 'Kontrak / perjanjian',
        'quotation' => 'Penawaran bertanda tangan',
        'kyc' => 'KYC / identitas',
        'other' => 'Lainnya',
    ];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'expiry_notified_at' => 'datetime', 'size' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeExpiringWithin(Builder $query, int $days): void
    {
        $query->whereNotNull('expires_on')->where('expires_on', '<=', now()->addDays($days)->toDateString());
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(now()->startOfDay());
    }
}
