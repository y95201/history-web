<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 媒体资源模型
 * 图片、视频、音频、3D 模型等
 */
class MediaAsset extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title', 'media_type', 'file_name', 'mime_type', 'file_size',
        'disk', 'path', 'url',
        'mediable_type', 'mediable_id',
        'license', 'source', 'source_url', 'is_original',
        'description', 'status',
    ];

    public function mediable(): MorphTo
    {
        return $this->morphTo();
    }

    /** 获取完整 URL */
    public function getFullUrlAttribute(): string
    {
        if ($this->url) return $this->url;
        return storage_path("app/{$this->disk}/{$this->path}");
    }
}
