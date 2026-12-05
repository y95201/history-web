<?php

namespace App\Models\Data;

use Illuminate\Database\Eloquent\Model;

class MergeCandidate extends Model
{
    protected $fillable = [
        'entity_type', 'primary_entity_id', 'candidate_entity_id',
        'score', 'reason', 'status', 'reviewed_at',
    ];

    protected $casts = [
        'score' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];
}
