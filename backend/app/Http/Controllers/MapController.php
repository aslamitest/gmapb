<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Http\Request;

class MapController extends Controller
{
    public function show(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return $this->relativeRedirect(route('home', [], false));
        }

        return response()->view('map', compact('group', 'member'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function sync(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        return $this->syncMember($request, $group, $member);
    }

    public function syncWithToken(Request $request, Group $group)
    {
        $token = $request->header('X-Member-Token') ?: $request->input('token');
        if (!is_string($token) || $token === '' || strlen($token) > 100) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $member = GroupMember::where('group_id', $group->id)->where('token', $token)->first();
        if (!$member) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        return $this->syncMember($request, $group, $member);
    }

    private function syncMember(Request $request, Group $group, GroupMember $member)
    {
        $data = $request->validate([
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ]);

        if (array_key_exists('lat', $data) && array_key_exists('lng', $data) && $data['lat'] !== null) {
            $member->forceFill(['lat' => $data['lat'], 'lng' => $data['lng']])->save();
        }
        $member->forceFill(['last_seen_at' => now()])->save();

        $cutoff = now()->subSeconds(20);
        $all = GroupMember::where('group_id', $group->id)
            ->get(['id', 'name', 'color', 'lat', 'lng', 'last_seen_at']);
        $active = $all->filter(fn($m) => $m->last_seen_at && $m->last_seen_at >= $cutoff);

        return response()->json([
            'members' => $active->whereNotNull('lat')->values(),
            'all_members' => $all->map(fn($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'color' => $m->color,
                'active' => $m->last_seen_at && $m->last_seen_at >= $cutoff,
            ])->values(),
            'active_count' => $active->count(),
            'member_count' => $all->count(),
            'self' => ['id' => $member->id, 'name' => $member->name],
            // فقط شناسه‌ی نسخه و خلاصه‌ی مسیر؛ هندسه در یک درخواست جدا و شرطی (۳۰۴) گرفته می‌شود.
            'route' => $this->routeDescriptor($group),
        ]);
    }

    private function routeDescriptor(Group $group)
    {
        if (!$group->route_rev) {
            return null;
        }

        return [
            'rev' => $group->route_rev,
            'distance' => $group->route_distance,
            'duration' => $group->route_duration,
            'by' => $group->route_set_name,
            'at' => optional($group->route_set_at)->toIso8601String(),
            'direct' => !$group->route_geom,
        ];
    }

    private function member(Request $request)
    {
        return GroupMember::find($request->session()->get('member_id'));
    }
}
