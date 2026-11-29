<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AudioMessage extends Model
{
    protected $fillable = [
        'group_id', 'member_id', 'filename', 'path', 'mime', 'size', 'sent_at',
    ];

    protected $casts = [
        'size' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function member()
    {
        return $this->belongsTo(GroupMember::class);
    }
}
