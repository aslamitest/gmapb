<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    protected $fillable = [
        'default_location_history_enabled',
        'default_location_history_min_distance',
        'default_audio_limit',
        'default_audio_retention_days',
    ];

    protected $casts = [
        'default_location_history_enabled' => 'boolean',
        'default_location_history_min_distance' => 'integer',
        'default_audio_limit' => 'integer',
        'default_audio_retention_days' => 'integer',
    ];

    public static function current(): self
    {
        return static::query()->first() ?? static::create(['id' => 1]);
    }
}
