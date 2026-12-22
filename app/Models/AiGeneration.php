<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiGeneration extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'provider', 'model', 'target', 'subject', 'success', 'error', 'input_tokens', 'output_tokens', 'duration_ms'];

    protected function casts(): array
    {
        return ['success' => 'boolean', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
