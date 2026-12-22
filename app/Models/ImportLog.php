<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportLog extends Model
{
    protected $fillable = ['url', 'status', 'message', 'movie_id', 'user_id'];

    public function movie(): BelongsTo
    {
        return $this->belongsTo(Movie::class);
    }
}
