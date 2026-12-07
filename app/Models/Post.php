<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Post extends Model
{
    use HasSlug;

    protected $fillable = [
        'user_id', 'title', 'slug', 'category_id', 'excerpt', 'content', 'thumbnail', 'is_published',
        'published_at', 'meta_title', 'meta_description', 'image_alt', 'noindex', 'focus_keyword',
    ];

    protected string $publicRoute = 'posts.show';

    protected $casts = [
        'is_published' => 'boolean',
        'published_at' => 'datetime',
        'noindex' => 'boolean',
    ];

    /** A writer (Penulis) can never publish: their saves always stay drafts until an Editor publishes. */
    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            if (auth()->user()?->isWriter()) {
                $post->is_published = false;
            }
        });
    }

    /** One of the program categories (Bimtek & Training), shared with topics and classes. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->orderByDesc('published_at');
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        return $this->thumbnail ? Storage::disk('public')->url($this->thumbnail) : null;
    }

    public function getCategoryLabelAttribute(): string
    {
        return $this->category?->name ?? 'Materi Bimtek';
    }

    public function getSummaryAttribute(): string
    {
        return $this->excerpt ?: Str::limit(strip_tags((string) $this->content), 160);
    }

    public function getReadingTimeAttribute(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags((string) $this->content)) / 200));
    }
}
