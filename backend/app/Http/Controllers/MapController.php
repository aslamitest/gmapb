<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\LocationHistoryPoint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MapController extends Controller
{
    public function page(Request $request)
    {
        $user = Auth::user();
        $member = $this->resolveActiveMember($request, $user);
        $group = $member ? $member->group : null;

        $invitations = $user ? GroupMember::with('group', 'invitedBy')
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->latest()->get() : collect();

        $historyToken = $user ? $user->ensureLocationHistoryToken() : null;

        return response()->view('map', [
            'group' => $group,
            'member' => $member,
            'user' => $user,
            'invitations' => $invitations,
            'isOwner' => $group && $user && $group->owner_user_id === $user->id,
            'canUseGroupFeatures' => (bool) $member && $member->status === 'accepted',
            'historyEnabled' => (bool) ($user && $user->effectiveLocationHistoryEnabled()),
            'historyMinDistance' => $user ? $user->effectiveLocationHistoryMinDistance() : 10,
            'historyEnabledUseDefault' => (bool) ($user && $user->location_history_enabled_use_default),
            'historyMinDistanceUseDefault' => (bool) ($user && $user->location_history_min_distance_use_default),
            'historyToken' => $historyToken,
            'syncInterval' => (int) AppSetting::current()->location_sync_interval,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function show(Request $request, Group $group)
    {
        $user = Auth::user();
        $member = $this->acceptedMembership($user, $group);
        if (!$member) {
            return $this->relativeRedirect(route('map.page', [], false));
        }
        $this->setActiveMember($request, $member);
        return $this->relativeRedirect(route('map.page', [], false));
    }

    public function sync(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id || $member->status !== 'accepted') {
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
        if (!$member || $member->status !== 'accepted') {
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

            $user = $member->user;
            if ($user) {
                LocationHistoryPoint::record($user, (float) $data['lat'], (float) $data['lng']);
            }
        }
        $member->forceFill(['last_seen_at' => now()])->save();

        $cutoff = now()->subSeconds(20);
        $all = GroupMember::where('group_id', $group->id)
            ->where('status', 'accepted')
            ->get(['id', 'name', 'color', 'lat', 'lng', 'last_seen_at']);
        $active = $all->filter(fn($m) => $m->last_seen_at && $m->last_seen_at >= $cutoff);

        $isOwner = $group->owner_user_id && $member->user_id === $group->owner_user_id;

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
            'self' => ['id' => $member->id, 'name' => $member->name, 'is_owner' => $isOwner],
            'route' => $this->routeDescriptor($group),
        ]);
    }

    private function routeDescriptor(Group $group)
    {
        if (!$group->route_rev) return null;
        return [
            'rev' => $group->route_rev,
            'distance' => $group->route_distance,
            'duration' => $group->route_duration,
            'by' => $group->route_set_name,
            'at' => optional($group->route_set_at)->toIso8601String(),
            'direct' => !$group->route_geom,
        ];
    }

    private function resolveActiveMember(Request $request, $user): ?GroupMember
    {
        if (!$user) return null;
        $memberId = $request->session()->get('member_id');
        $member = $memberId ? GroupMember::with('group')->find($memberId) : null;
        if ($member && $member->user_id === $user->id && $member->status === 'accepted') {
            return $member;
        }
        $member = GroupMember::with('group')
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->latest('updated_at')->first();
        if ($member) $this->setActiveMember($request, $member);
        return $member;
    }

    private function acceptedMembership($user, Group $group): ?GroupMember
    {
        if (!$user) return null;
        return GroupMember::where('group_id', $group->id)
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->first();
    }

    private function setActiveMember(Request $request, GroupMember $member): void
    {
        session([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => $member->token,
        ]);
    }

    private function member(Request $request)
    {
        return GroupMember::find($request->session()->get('member_id'));
    }
}
