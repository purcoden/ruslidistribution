<?php

namespace App\Modules\Campaigns\Models;

use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['created_by', 'name', 'preheader', 'blocks'])]
class CampaignTemplate extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['blocks' => 'array'];
    }
}
