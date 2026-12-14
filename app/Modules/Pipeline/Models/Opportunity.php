<?php

namespace App\Modules\Pipeline\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Support\Access;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\Engagement;
use App\Support\Enums\OpportunityStage;
use Database\Factories\OpportunityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Peluang penjualan yang bergerak di Kanban. Perpindahan tahap hanya lewat
 * TransitionOpportunity agar aturan dan riwayatnya konsisten.
 */
#[Fillable(['branch_id', 'customer_id', 'owner_id', 'source_id', 'title', 'service_types', 'est_value_idr', 'next_visit_at'])]
class Opportunity extends Model
{
    /** @use HasFactory<OpportunityFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $attributes = [
        'stage' => 'new',
        'engagement' => 'none',
        'est_value_idr' => 0,
    ];

    protected static function newFactory(): OpportunityFactory
    {
        return OpportunityFactory::new();
    }

    protected function casts(): array
    {
        return [
            'stage' => OpportunityStage::class,
            'engagement' => Engagement::class,
            'service_types' => 'array',
            'est_value_idr' => 'integer',
            'next_visit_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'source_id');
    }

    public function lostReason(): BelongsTo
    {
        return $this->belongsTo(LostReason::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(StageHistory::class)->latest('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        app(Access::class)->scopeVisible($query, $user);
    }

    /**
     * Lead yang belum punya sales pemilik dan masih terbuka.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUnassigned(Builder $query): void
    {
        $query->whereNull('owner_id')->whereNotIn('stage', [OpportunityStage::Won->value, OpportunityStage::Lost->value]);
    }
}
