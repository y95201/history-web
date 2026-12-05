<?php

namespace App\Models\Data;

use Illuminate\Database\Eloquent\Model;

class CoverageSnapshot extends Model
{
    protected $fillable = ['scope', 'scope_key', 'metrics', 'computed_at'];

    protected $casts = [
        'metrics' => 'array',
        'computed_at' => 'datetime',
    ];
}
