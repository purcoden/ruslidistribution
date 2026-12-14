<?php

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'type'])]
class NotificationMute extends Model
{
    public const UPDATED_AT = null;
}
