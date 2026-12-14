<?php

namespace App\Modules\Visits\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Models\Branch;
use App\Modules\Pipeline\Models\Opportunity;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\VisitApproval;
use App\Support\Enums\VisitReview;
use App\Support\Enums\VisitStatus;
use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Perubahan status, persetujuan, dan review hanya lewat Action di App\Modules\Visits\Actions.
 */
#[Fillable(['branch_id', 'customer_id', 'opportunity_id', 'user_id', 'created_by', 'scheduled_at', 'purpose'])]
class Visit extends Model
{
    /** @use HasFactory<VisitFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $attributes = [
        'status' => 'planned',
        'approval' => 'pending',
        'review' => 'none',
    ];

    protected static function newFactory(): VisitFactory
    {
        return VisitFactory::new();
    }

    protected function casts(): array
    {
        return [
            'status' => VisitStatus::class,
            'approval' => VisitApproval::class,
            'review' => VisitReview::class,
            'scheduled_at' => 'datetime',
            'approved_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'returned_office_at' => 'datetime',
            'clarification_at' => 'datetime',
            'clarification_replied_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function gpsLogs(): HasMany
    {
        return $this->hasMany(GpsLog::class)->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(VisitAttachment::class);
    }

    public function report(): HasOne
    {
        return $this->hasOne(VisitReport::class);
    }

    public function flags(): HasMany
    {
        return $this->hasMany(VisitFlag::class)->orderBy('id');
    }

    public function canCheckIn(): bool
    {
        return $this->status === VisitStatus::Planned && $this->approval === VisitApproval::Approved;
    }

    public function canCheckOut(): bool
    {
        return $this->status === VisitStatus::InProgress;
    }
}
