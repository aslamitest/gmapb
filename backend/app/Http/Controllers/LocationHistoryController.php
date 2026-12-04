<?php

namespace App\Http\Controllers;

use App\Models\LocationHistoryPoint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class LocationHistoryController extends Controller
{
    public function toggle(Request $request)
    {
        $user = Auth::user();
        $next = !$user->effectiveLocationHistoryEnabled();
        $user->forceFill([
            'location_history_enabled' => $next,
            'location_history_enabled_use_default' => false,
        ])->save();

        return $this->relativeRedirect(route('map.page', [], false))
            ->with('status', $next
                ? 'ذخیره‌ی موقعیت با تاریخ و ساعت فعال شد.'
                : 'ذخیره‌ی موقعیت غیرفعال شد.');
    }

    public function storePoint(Request $request)
    {
        $user = Auth::user();
        if (!$user->effectiveLocationHistoryEnabled()) {
            return response()->json(['stored' => false, 'enabled' => false]);
        }

        $data = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        $stored = LocationHistoryPoint::record($user, (float) $data['lat'], (float) $data['lng']);

        return response()->json(['stored' => $stored, 'enabled' => true]);
    }

    public function storePointWithToken(Request $request)
    {
        $token = $request->header('X-History-Token') ?: $request->input('token');
        if (!is_string($token) || $token === '' || strlen($token) > 100) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $user = \App\Models\User::where('location_history_token', $token)->first();
        if (!$user) {
            return response()->json(['error' => 'unauthorized'], 401);
        }
        if (!$user->effectiveLocationHistoryEnabled()) {
            return response()->json(['stored' => false, 'enabled' => false]);
        }

        $data = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        $stored = LocationHistoryPoint::record($user, (float) $data['lat'], (float) $data['lng']);

        return response()->json(['stored' => $stored, 'enabled' => true]);
    }

    public function dates(Request $request)
    {
        $user = Auth::user();

        $dates = LocationHistoryPoint::query()
            ->where('user_id', $user->id)
            ->selectRaw('DATE(recorded_at) as date, COUNT(*) as points')
            ->groupByRaw('DATE(recorded_at)')
            ->orderByDesc('date')
            ->limit(120)
            ->get()
            ->map(fn ($row) => [
                'date' => (string) $row->date,
                'points' => (int) $row->points,
            ])
            ->values();

        return response()->json(['dates' => $dates])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function route(Request $request)
    {
        $data = $request->validate(['date' => 'required|date_format:Y-m-d']);
        $user = Auth::user();

        $start = Carbon::createFromFormat('Y-m-d', $data['date'], config('app.timezone'))->startOfDay();

        $points = LocationHistoryPoint::query()
            ->where('user_id', $user->id)
            ->whereBetween('recorded_at', [$start, $start->copy()->endOfDay()])
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get(['lat', 'lng', 'recorded_at'])
            ->map(fn ($point) => [
                'lat' => (float) $point->lat,
                'lng' => (float) $point->lng,
                'at' => $point->recorded_at ? $point->recorded_at->toIso8601String() : null,
            ])
            ->values();

        return response()->json(['date' => $data['date'], 'points' => $points])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
