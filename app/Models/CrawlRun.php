<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrawlRun extends Model
{
    protected $fillable = ['start_url', 'host', 'status', 'max_pages', 'max_depth', 'options', 'seeded',
        'pages_visited', 'titles_found', 'message', 'user_id', 'finished_at'];

    protected function casts(): array
    {
        return ['options' => 'array', 'seeded' => 'boolean', 'finished_at' => 'datetime'];
    }

    public function pages(): HasMany
    {
        return $this->hasMany(CrawlPage::class);
    }

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    /** Running, but no batch has reported in for a while: the worker stopped (restart, deploy). */
    public function isStalled(): bool
    {
        return $this->isRunning() && $this->updated_at?->lt(now()->subMinutes(10));
    }

    /** @return array<string,mixed> the progress shown on the import page */
    public function progress(): array
    {
        return [
            'status' => $this->status,
            'stalled' => $this->isStalled(),
            'visited' => $this->pages_visited,
            'max_pages' => $this->max_pages,
            'waiting' => $this->pages()->where('status', 'pending')->count(),
            'titles' => $this->titles_found,
            'message' => $this->message,
        ];
    }
}
