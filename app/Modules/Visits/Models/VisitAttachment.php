<?php

namespace App\Modules\Visits\Models;

use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['visit_id', 'path', 'original_name', 'mime', 'size'])]
class VisitAttachment extends Model
{
    use BelongsToCompany;
}
