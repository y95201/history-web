<?php

namespace App\Models\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataSource extends Model
{
    protected $fillable = [
        'key', 'name', 'institution', 'homepage_url', 'api_url', 'data_description',
        'time_coverage', 'geo_coverage', 'update_frequency', 'data_format', 'access_method',
        'license', 'license_url', 'commercial_use_allowed', 'attribution_required',
        'status', 'last_synced_at', 'notes',
    ];

    protected $casts = [
        'commercial_use_allowed' => 'boolean',
        'attribution_required' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function rawRecords(): HasMany
    {
        return $this->hasMany(RawRecord::class);
    }

    public function importRuns(): HasMany
    {
        return $this->hasMany(ImportRun::class);
    }

    public function externalMaps(): HasMany
    {
        return $this->hasMany(ExternalEntityMap::class);
    }
}
