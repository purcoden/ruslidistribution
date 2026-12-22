<?php

namespace App\Modules\Store\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['title', 'slug', 'category', 'excerpt', 'body', 'published_at'])]
class StoreArticle extends Model
{
    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $article) => $article->cover_path && Storage::disk('public')->delete($article->cover_path));
    }

    /** @param  Builder<self>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    /** About 200 words a minute, rounded up. */
    public function readMinutes(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags($this->body)) / 200));
    }

    /** A slug not yet used by another article of the company. */
    public static function uniqueSlug(int $companyId, string $title, ?int $ignore = null): string
    {
        $base = Str::slug($title) ?: 'article';
        $slug = Str::limit($base, 150, '');
        for ($i = 2; static::query()->where('company_id', $companyId)->where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists(); $i++) {
            $slug = Str::limit($base, 145, '')."-{$i}";
        }

        return $slug;
    }
}
