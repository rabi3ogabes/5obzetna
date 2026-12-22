<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Subscriber extends Model
{
    protected $fillable = ['name', 'email', 'phone', 'source', 'is_active', 'consented_at', 'ip_hash', 'unsubscribe_token'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'consented_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Subscriber $s) {
            $s->unsubscribe_token ??= Str::random(48);
        });
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function unsubscribeUrl(): string
    {
        return route('unsubscribe', $this->unsubscribe_token);
    }
}
