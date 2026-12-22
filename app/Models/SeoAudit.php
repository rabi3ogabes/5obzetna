<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SeoAudit extends Model
{
    protected $fillable = ['url', 'label', 'auditable_type', 'auditable_id', 'score', 'checks'];

    protected function casts(): array
    {
        return ['checks' => 'array'];
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function grade(): string
    {
        return match (true) {
            $this->score >= 80 => 'good',
            $this->score >= 50 => 'ok',
            default => 'bad',
        };
    }
}
