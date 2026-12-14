<?php

namespace App\Modules\Analytics\Models;

use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Status persetujuan target satu bulan: draft -> submitted -> approved.
 * Tidak ada baris = draft. Perubahan hanya lewat TargetController.
 */
class TargetPeriod extends Model
{
    use BelongsToCompany;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['month' => 'date', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public static function forMonth(string $month): self
    {
        return self::query()->whereDate('month', $month)->first() ?? new self(['month' => $month, 'status' => 'draft']);
    }
}
