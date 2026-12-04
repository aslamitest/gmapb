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
        'audio_limit_use_default',
        'audio_retention_days',
        'audio_retention_days_use_default',
    ];

    protected $casts = [
        'route_points' => 'array',
        'route_geom' => 'array',
        'route_set_at' => 'datetime',
        'audio_limit' => 'integer',
        'audio_limit_use_default' => 'boolean',
        'audio_retention_days' => 'integer',
        'audio_retention_days_use_default' => 'boolean',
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

    public function effectiveAudioLimit(): ?int
    {
        $defaults = AppSetting::current();
        $value = $this->audio_limit_use_default ? $defaults->default_audio_limit : $this->audio_limit;
        if ($value === null) return null;
        $value = (int) $value;
        return $value > 0 ? $value : null;
    }

    public function effectiveAudioRetentionDays(): ?int
    {
        $defaults = AppSetting::current();
        $value = $this->audio_retention_days_use_default ? $defaults->default_audio_retention_days : $this->audio_retention_days;
        if ($value === null) return null;
        $value = (int) $value;
        return $value > 0 ? $value : null;
    }

    public function pruneAudios()
    {
        $retentionDays = $this->effectiveAudioRetentionDays();
        if ($retentionDays) {
            $cutoff = now()->subDays($retentionDays);
            $old = $this->audioMessages()
                ->whereRaw('COALESCE(sent_at, created_at) < ?', [$cutoff])
                ->get();
            $this->deleteAudioFiles($old);
            foreach ($old as $message) {
                $message->delete();
            }
        }

        $limit = $this->effectiveAudioLimit();
        if ($limit) {
            $extras = $this->audioMessages()
                ->orderByRaw('COALESCE(sent_at, created_at) desc')
                ->orderByDesc('id')
                ->get()
                ->skip($limit);
            $this->deleteAudioFiles($extras);
            foreach ($extras as $message) {
                $message->delete();
            }
        }
    }
}
