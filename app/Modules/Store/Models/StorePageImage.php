<?php

namespace App\Modules\Store\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Fillable(['company_id', 'page', 'path', 'sort'])]
class StorePageImage extends Model
{
    protected static function booted(): void
    {
        static::deleted(fn (self $image) => Storage::disk('public')->delete($image->path));
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
