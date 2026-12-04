<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 历史作品模型
 * 书籍、绘画、雕塑、建筑、音乐等
 */
class HistoricalWork extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title', 'title_en', 'original_title', 'alternative_titles', 'work_type',
        'civilization_id', 'period_id',
        'created_year', 'year_precision', 'creation_start_year', 'creation_end_year', 'time_precision',
        'creator_display', 'origin_location',
        'description', 'content',
        'media_asset_id', 'source_reference_id',
        'license', 'copyright_status', 'source_url',
        'view_count', 'status',
    ];

    protected $casts = [
        'alternative_titles' => 'array',
    ];

    public const WORK_TYPE_NAMES = [
        'book' => '书籍',
        'painting' => '绘画',
        'sculpture' => '雕塑',
        'architecture' => '建筑',
        'music' => '音乐',
        'poetry' => '诗歌',
        'artifact' => '文物',
        'film' => '电影',
        'other' => '其他',
    ];

    public function sourceReference(): BelongsTo
    {
        return $this->belongsTo(SourceReference::class, 'source_reference_id');
    }

    public function civilization(): BelongsTo
    {
        return $this->belongsTo(Civilization::class, 'civilization_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(HistoricalPeriod::class, 'period_id');
    }

    public function people(): BelongsToMany
    {
        return $this->belongsToMany(HistoricalPerson::class, 'person_works', 'work_id', 'person_id')
            ->withPivot(['role'])
            ->withTimestamps();
    }

    // ============ 作用域 ============

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    // ============ 访问器 ============

    /** 作品类型中文名 */
    public function getWorkTypeNameAttribute(): string
    {
        return self::WORK_TYPE_NAMES[$this->work_type] ?? ($this->work_type ?? '其他');
    }
}
