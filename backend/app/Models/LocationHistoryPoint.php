<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LocationHistoryPoint extends Model
{
    protected $fillable = ['user_id', 'lat', 'lng', 'recorded_at'];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'recorded_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function record(User $user, float $lat, float $lng): bool
    {
        if (!$user->effectiveLocationHistoryEnabled()) {
            return false;
        }

        $minDistance = max(0.0, (float) $user->effectiveLocationHistoryMinDistance());
        $last = static::where('user_id', $user->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first(['lat', 'lng']);

        if ($last && static::distanceMeters((float) $last->lat, (float) $last->lng, $lat, $lng) <= $minDistance) {
            return false;
        }

        static::create([
            'user_id' => $user->id,
            'lat' => $lat,
            'lng' => $lng,
            'recorded_at' => now(),
        ]);

        return true;
    }

    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earth * asin(min(1.0, sqrt($a)));
    }
}
