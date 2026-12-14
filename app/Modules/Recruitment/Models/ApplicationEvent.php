<?php

namespace App\Modules\Recruitment\Models;

use App\Models\User;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationEvent extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id'];

    public const LABELS = [
        'applied' => 'Melamar', 'stage' => 'Pindah tahap', 'note' => 'Catatan', 'decision' => 'Keputusan management',
        'notified' => 'Pesan terkirim', 'imported' => 'Diimpor', 'screened' => 'Penyaringan otomatis',
    ];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
