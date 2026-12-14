<?php

namespace App\Modules\Recruitment\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Organization\Models\Branch;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class JobPosting extends Model
{
    use Auditable, BelongsToCompany;

    protected $table = 'job_postings';

    protected $guarded = ['id', 'company_id'];

    public const TYPES = ['tetap' => 'Karyawan tetap', 'kontrak' => 'Kontrak', 'magang' => 'Magang', 'harian' => 'Harian / borongan'];

    public const STATUSES = ['draft' => 'Draf', 'open' => 'Dibuka', 'closed' => 'Ditutup'];

    public const MODES = ['off' => 'Mati (tanpa penyaringan otomatis)', 'rules' => 'Aturan (penyaring + skor)'];

    protected function casts(): array
    {
        return [
            'closes_on' => 'date', 'published_at' => 'datetime', 'auto_reject_knockout' => 'boolean', 'cv_required' => 'boolean',
            'questions' => 'array', 'must_have' => 'array', 'nice_to_have' => 'array',
        ];
    }

    public static function makeSlug(string $title): string
    {
        return Str::limit(Str::slug($title), 120, '').'-'.Str::lower(Str::random(5));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'job_id');
    }

    /** Terbuka untuk pelamar baru: status dibuka dan belum lewat batas tanggal. */
    public function acceptsApplications(): bool
    {
        return $this->status === 'open' && ($this->closes_on === null || ! $this->closes_on->isPast() || $this->closes_on->isToday());
    }

    public function scopeAcceptingApplications($query)
    {
        return $query->where('status', 'open')->where(fn ($q) => $q->whereNull('closes_on')->orWhereDate('closes_on', '>=', now()->toDateString()));
    }
}
