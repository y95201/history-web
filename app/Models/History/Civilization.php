<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 文明模型
 * 如：中华文明、伊斯兰文明、基督教文明、印度文明等
 */
class Civilization extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'name_en',
        'parent_id',
        'description',
        'start_year',
        'end_year',
        'sort_order',
        'status',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function politicalEntities(): HasMany
    {
        return $this->hasMany(PoliticalEntity::class, 'civilization_id');
    }

    public function people(): HasMany
    {
        return $this->hasMany(HistoricalPerson::class, 'civilization_id');
    }

    public function works(): HasMany
    {
        return $this->hasMany(HistoricalWork::class, 'civilization_id');
    }
}
