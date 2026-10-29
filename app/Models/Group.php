<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Group extends Model
{
    protected $fillable = [
        'name',
        'code',
        'route_rev',
        'route_points',
        'route_geom',
        'route_distance',
        'route_duration',
        'route_set_by',
        'route_set_name',
        'route_set_at',
    ];

    protected $casts = [
        'route_points' => 'array',
        'route_geom' => 'array',
        'route_set_at' => 'datetime',
    ];

    public function members()
    {
        return $this->hasMany(GroupMember::class);
    }
}
