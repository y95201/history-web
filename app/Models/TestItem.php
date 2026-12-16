<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TestItem extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'category',
        'year',
        'description',
        'source',
        'importance',
        'status',
    ];

    protected $casts = [
        'importance' => 'float',
        'status' => 'boolean',
    ];
}
