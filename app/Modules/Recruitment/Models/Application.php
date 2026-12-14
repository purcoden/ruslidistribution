<?php

namespace App\Modules\Recruitment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Application extends Model
{
    use Auditable, BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    public const STAGES = [
        'applied' => 'Melamar', 'screening' => 'Screening', 'shortlisted' => 'Shortlist', 'interview' => 'Interview',
        'offer' => 'Offer', 'hired' => 'Diterima', 'rejected' => 'Ditolak',
    ];

    public const SOURCES = ['web' => 'Website', 'jobstreet' => 'Jobstreet', 'referral' => 'Referral', 'lainnya' => 'Lainnya'];

    public const DECISIONS = ['approved' => 'Disetujui', 'rejected' => 'Ditolak', 'hold' => 'Ditahan'];

    /** Tahap yang sudah masuk paket rekomendasi untuk management. */
    public const RECOMMENDED_STAGES = ['shortlisted', 'interview', 'offer'];

    protected $auditExclude = ['answers', 'notes'];

    protected function casts(): array
    {
        return [
            'answers' => 'array', 'knockout_reasons' => 'array', 'score_breakdown' => 'array', 'knockout_failed' => 'boolean',
            'decision_on' => 'date', 'applied_at' => 'datetime', 'stage_changed_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'job_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class)->latest('id');
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage] ?? $this->stage;
    }

    public function isFinal(): bool
    {
        return in_array($this->stage, ['hired', 'rejected'], true);
    }

    /** Urutan peringkat: lolos penyaring dulu, lalu skor tertinggi, lalu yang paling awal melamar. */
    public function scopeRanked($query)
    {
        return $query->orderBy('knockout_failed')->orderByRaw('score IS NULL')->orderByDesc('score')->orderBy('applied_at');
    }
}
