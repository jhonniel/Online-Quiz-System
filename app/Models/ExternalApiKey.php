<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExternalApiKey extends Model
{
    protected $fillable = [
        'name',
        'created_by',
        'key_prefix',
        'key_hash',
        'is_active',
        'last_used_at',
        'last_used_ip',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected $casts = [
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
    ];
}
