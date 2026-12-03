<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupMember extends Model
{
    protected $fillable = [
        'group_id', 'user_id', 'name', 'status', 'invited_phone', 'invited_by_user_id',
        'token', 'color', 'lat', 'lng', 'last_seen_at', 'responded_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'responded_at' => 'datetime',
    ];

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function invitedBy()
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }
}
