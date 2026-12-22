<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Category extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'meta_title', 'meta_description', 'focus_keyword',
        'sort_order', 'is_active', 'show_in_menu', 'show_on_home'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_in_menu' => 'boolean', 'show_on_home' => 'boolean'];
    }

    public function movies(): BelongsToMany
    {
        return $this->belongsToMany(Movie::class);
    }

    public function seoAudit(): MorphOne
    {
        return $this->morphOne(SeoAudit::class, 'auditable');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    public function url(): string
    {
        return route('category.show', $this->slug);
    }
}
