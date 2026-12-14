<?php

namespace App\Modules\Campaigns\Models;

use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['campaign_id', 'recipient_id', 'url'])]
class CampaignClick extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;
}
