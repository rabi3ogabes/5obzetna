<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactMessage extends Model
{
    public const TYPES = ['contact' => 'Contact', 'suggestion' => 'Suggestion', 'report' => 'Report a problem'];

    protected $fillable = ['type', 'name', 'email', 'phone', 'subject', 'message', 'ip_hash', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
