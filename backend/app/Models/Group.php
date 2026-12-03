<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Group extends Model
{
    protected $fillable = [
        'name',
        'code',
        'owner_user_id',
        'route_rev',
        'route_points',
        'route_geom',
        'route_distance',
        'route_duration',
        'route_set_by',
        'route_set_name',
        'route_set_at',
        'audio_limit',
        'audio_retention_days',
    ];

    protected $casts = [
        'route_points' => 'array',
        'route_geom' => 'array',
        'route_set_at' => 'datetime',
        'audio_limit' => 'integer',
        'audio_retention_days' => 'integer',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function members()
    {
        return $this->hasMany(GroupMember::class);
    }

    public function acceptedMembers()
    {
        return $this->members()->where('status', 'accepted');
    }

    public function audioMessages()
    {
        return $this->hasMany(AudioMessage::class);
    }

    public function deleteAudioFiles($messages)
    {
        foreach ($messages as $message) {
            if ($message->path && Storage::disk('uploads')->exists($message->path)) {
                Storage::disk('uploads')->delete($message->path);
            }
        }
    }

    public function pruneAudios()
    {
        if ($this->audio_retention_days) {
            $cutoff = now()->subDays($this->audio_retention_days);
            $old = $this->audioMessages()
                ->whereRaw('COALESCE(sent_at, created_at) < ?', [$cutoff])
                ->get();
            $this->deleteAudioFiles($old);
            foreach ($old as $message) {
                $message->delete();
            }
        }

        if ($this->audio_limit) {
            $extras = $this->audioMessages()
                ->orderBy('id', 'desc')
                ->get()
                ->skip($this->audio_limit);
            $this->deleteAudioFiles($extras);
            foreach ($extras as $message) {
                $message->delete();
            }
        }
    }
}
