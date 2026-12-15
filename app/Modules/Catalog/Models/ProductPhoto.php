<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Fillable(['path', 'sort'])]
class ProductPhoto extends Model
{
    protected static function booted(): void
    {
        static::deleted(fn (self $photo) => Storage::disk('public')->delete($photo->path));
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
