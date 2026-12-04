<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'unique_code', 'name', 'phone', 'password', 'location', 'group_number',
        'sms_code', 'sms_code_expires_at', 'phone_verified_at', 'location_history_enabled', 'location_history_enabled_use_default', 'location_history_min_distance', 'location_history_min_distance_use_default',
    ];

    protected $hidden = ['password', 'remember_token', 'sms_code'];

    protected $casts = [
        'sms_code_expires_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'location_history_enabled' => 'boolean',
        'location_history_enabled_use_default' => 'boolean',
        'location_history_min_distance' => 'integer',
        'location_history_min_distance_use_default' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    public function groupMembers()
    {
        return $this->hasMany(GroupMember::class);
    }

    public function ownedGroups()
    {
        return $this->hasMany(Group::class, 'owner_user_id');
    }

    public function effectiveLocationHistoryEnabled(): bool
    {
        if ($this->location_history_enabled_use_default) {
            return (bool) AppSetting::current()->default_location_history_enabled;
        }
        return (bool) $this->location_history_enabled;
    }

    public function effectiveLocationHistoryMinDistance(): int
    {
        $value = $this->location_history_min_distance_use_default
            ? AppSetting::current()->default_location_history_min_distance
            : $this->location_history_min_distance;
        return max(0, (int) ($value ?? 10));
    }
}
