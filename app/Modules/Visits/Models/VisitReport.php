<?php

namespace App\Modules\Visits\Models;

use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\VisitOutcome;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['visit_id', 'outcome', 'services', 'summary', 'obstacles', 'needs_special_rate', 'wants_quotation', 'next_follow_up_on'])]
class VisitReport extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'outcome' => VisitOutcome::class,
            'services' => 'array',
            'needs_special_rate' => 'boolean',
            'wants_quotation' => 'boolean',
            'next_follow_up_on' => 'date',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
