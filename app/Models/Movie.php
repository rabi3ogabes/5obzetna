<?php

namespace App\Models;

use App\Support\VideoSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Movie extends Model
{
    public const TYPES = ['movie' => 'Movie', 'series' => 'Series', 'show' => 'TV show'];

    public const QUALITIES = ['4K', 'FHD', 'HD', 'SD', 'CAM'];

    protected $fillable = ['type', 'title', 'original_title', 'slug', 'excerpt', 'description', 'poster', 'backdrop',
        'year', 'duration', 'quality', 'rating', 'language', 'country', 'director', 'cast', 'trailer_url', 'video_url',
        'meta_title', 'meta_description', 'focus_keyword', 'is_featured', 'is_published', 'published_at', 'source_url'];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'rating' => 'float',
        ];
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class)->orderBy('season')->orderBy('number');
    }

    public function seoAudit(): MorphOne
    {
        return $this->morphOne(SeoAudit::class, 'auditable');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function isEpisodic(): bool
    {
        return in_array($this->type, ['series', 'show'], true);
    }

    public function url(): string
    {
        return route('movie.show', $this->slug);
    }

    public function posterUrl(): string
    {
        return self::mediaUrl($this->poster) ?? asset('images/placeholder-poster.svg');
    }

    public function hasArtwork(): bool
    {
        return (bool) ($this->backdrop || $this->poster);
    }

    public function backdropUrl(): string
    {
        return self::mediaUrl($this->backdrop) ?? $this->posterUrl();
    }

    public static function mediaUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return Str::startsWith($path, ['http://', 'https://']) ? $path : Storage::disk('public')->url($path);
    }

    public function summary(int $limit = 160): string
    {
        $text = $this->excerpt ?: strip_tags((string) $this->description);

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $text)), $limit);
    }

    public function video(): ?VideoSource
    {
        return VideoSource::from($this->video_url);
    }

    public function trailer(): ?VideoSource
    {
        return VideoSource::from($this->trailer_url);
    }

    public function castList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->cast))));
    }
}
