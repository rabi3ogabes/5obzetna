<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Page extends Model
{
    protected $fillable = ['title', 'slug', 'content', 'meta_title', 'meta_description', 'focus_keyword',
        'is_published', 'show_in_footer', 'sort_order'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'show_in_footer' => 'boolean'];
    }

    public function seoAudit(): MorphOne
    {
        return $this->morphOne(SeoAudit::class, 'auditable');
    }

    public function url(): string
    {
        return route('page.show', $this->slug);
    }
}
