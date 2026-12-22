<?php

namespace App\Models;

use App\Support\VideoSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Episode extends Model
{
    protected $fillable = ['movie_id', 'season', 'number', 'title', 'slug', 'description', 'thumbnail',
        'video_url', 'duration', 'is_published', 'aired_at'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'aired_at' => 'datetime'];
    }

    public function movie(): BelongsTo
    {
        return $this->belongsTo(Movie::class);
    }

    public function label(): string
    {
        $name = __('Episode').' '.$this->number;
        if ($this->season > 1) {
            $name = __('Season').' '.$this->season.' - '.$name;
        }

        return $this->title ? $name.': '.$this->title : $name;
    }

    public function url(): string
    {
        return route('episode.show', [$this->movie->slug, $this->slug]);
    }

    public function thumbnailUrl(): string
    {
        return Movie::mediaUrl($this->thumbnail) ?? $this->movie->backdropUrl();
    }

    public function video(): ?VideoSource
    {
        return VideoSource::from($this->video_url);
    }
}
