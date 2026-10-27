<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupMember extends Model
{
    protected $fillable = ['group_id', 'name', 'token', 'color', 'lat', 'lng', 'last_seen_at'];

    protected $casts = ['last_seen_at' => 'datetime'];

    public function group()
    {
        return $this->belongsTo(Group::class);
    }
}
