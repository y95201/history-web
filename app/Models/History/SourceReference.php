<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 资料来源模型
 * 参考文献、网站、纪录片等
 */
class SourceReference extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'external_id', 'title', 'author', 'publisher', 'publish_year', 'source_type',
        'url', 'access_notes',
        'referenceable_type', 'referenceable_id',
        'status',
    ];

    public function referenceable(): MorphTo
    {
        return $this->morphTo();
    }
}
