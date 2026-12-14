<?php

namespace App\Modules\Pipeline\Models;

use App\Models\User;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\OpportunityStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StageHistory extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $table = 'opportunity_stage_history';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'from_stage' => OpportunityStage::class,
            'to_stage' => OpportunityStage::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
