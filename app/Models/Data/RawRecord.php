<?php

namespace App\Models\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RawRecord extends Model
{
    protected $fillable = [
        'data_source_id', 'external_id', 'record_type', 'source_url', 'fetched_at',
        'payload', 'payload_hash', 'import_status', 'error_message',
        'normalized_entity_type', 'normalized_entity_id',
    ];

    protected $casts = [
        'fetched_at' => 'datetime',
    ];

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    /** 解码原始负载 */
    public function decodedPayload(): array
    {
        $decoded = json_decode((string) $this->payload, true);

        return is_array($decoded) ? $decoded : [];
    }
}
