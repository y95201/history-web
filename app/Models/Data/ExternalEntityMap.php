<?php

namespace App\Models\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalEntityMap extends Model
{
    protected $fillable = [
        'entity_type', 'entity_id', 'data_source_id', 'external_id', 'external_url',
        'match_method', 'match_confidence', 'is_primary',
    ];

    protected $casts = [
        'match_confidence' => 'decimal:3',
        'is_primary' => 'boolean',
    ];

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }
}
