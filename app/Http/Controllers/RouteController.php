<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use App\Support\OsrmRouteService;
use Illuminate\Http\Request;

class RouteController extends Controller
{
    // مبدأ + تا هفت نقطه‌ی میانی + مقصد
    private const MAX_POINTS = 9;

    public function store(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $data = $request->validate([
            'points' => 'required|array|min:2|max:'.self::MAX_POINTS,
            'points.*.lat' => 'required|numeric|between:-90,90',
            'points.*.lng' => 'required|numeric|between:-180,180',
        ], [
            'points.required' => 'نقاط مسیر ارسال نشد.',
            'points.min' => 'مسیر حداقل به دو نقطه (مبدأ و مقصد) نیاز دارد.',
            'points.max' => 'مسیر حداکثر می‌تواند '.self::MAX_POINTS.' نقطه داشته باشد.',
        ], ['points' => 'نقاط مسیر']);

        $points = array_map(fn($p) => [(float) $p['lat'], (float) $p['lng']], $data['points']);

        // نقاط یکسان پشت‌سرهم بی‌فایده‌اند و مبدأ/مقصد هم‌نقطه مسیر نمی‌سازد.
        $points = array_map(fn($c) => [(float) $c[0], (float) $c[1]], OsrmRouteService::canonical($points));

        if (count($points) < 2) {
            return response()->json(['error' => 'مبدأ و مقصد نمی‌توانند یک نقطه باشند.'], 422);
        }

        if ($points === (array) $group->route_points && $group->route_geom) {
            // همان نقاط، همان مسیرِ کامل: نه نسخه عوض می‌شود نه درخواستی به سرویس مسیریابی می‌رود.
            // اگر هندسه نباشد باید دوباره حساب شود، وگرنه مسیر نقطه‌چین گیر می‌کند.
            return response()->json($this->payload($group, $member, true));
        }

        $result = OsrmRouteService::fetch($points);

        if ($result === null) {
            // مسیری که هندسه‌ی خیابانی ندارد روی نقشه «مسیر» نیست؛ پس هیچ چیزی ذخیره نمی‌شود
            // تا نسخه‌ی قبلی سالم بماند و کاربر بتواند دوباره تلاش کند.
            return response()->json([
                'error' => 'مسیریابی الان انجام نمی‌شود. چند لحظه دیگر دوباره امتحان کنید.',
            ], 503);
        }

        $group->forceFill([
            'route_rev' => bin2hex(random_bytes(6)),
            'route_points' => $points,
            'route_geom' => $result['coords'],
            'route_distance' => $result['distance'],
            'route_duration' => $result['duration'],
            'route_set_by' => $member->id,
            'route_set_name' => $member->name,
            'route_set_at' => now(),
        ])->save();

        $group->refresh();

        return response()->json($this->payload($group, $member));
    }

    public function geometry(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        if (!$group->route_rev) {
            return response()->json(['rev' => null]);
        }

        // سطرهای قدیمی ممکن است بی‌هندسه مانده باشند (سرویس مسیریابی آن لحظه پایین بوده).
        // همین‌جا حساب می‌شود تا نقشه به‌جای خط‌چین، مسیر واقعی را بگیرد.
        $wasMissing = !$group->route_geom;

        if ($wasMissing && $group->route_points) {
            $result = OsrmRouteService::fetch((array) $group->route_points);

            if ($result !== null) {
                $group->forceFill([
                    'route_geom' => $result['coords'],
                    'route_distance' => $result['distance'],
                    'route_duration' => $result['duration'],
                ])->save();

                $group->refresh();
            }
        }

        // کلاینت نسخه‌ی همراهش را می‌فرستد؛ اگر همان است، هندسه ارسال نمی‌شود.
        // ۳۰۴ یعنی «نسخه‌ی تو کامل است»، پس هرگز وقتی هندسه نبود (یا همین الان تازه
        // محاسبه شد) فرستاده نمی‌شود؛ وگرنه کلاینت بی‌هندسه می‌ماند و خط‌چین گیر می‌کند.
        if (!$wasMissing && hash_equals($group->route_rev, (string) $request->query('rev'))) {
            return response('', 304);
        }

        return response()->json([
            'rev' => $group->route_rev,
            'points' => $group->route_points,
            'coords' => $group->route_geom,
            'distance' => $group->route_distance,
            'duration' => $group->route_duration,
            'by' => $group->route_set_name,
            'at' => optional($group->route_set_at)->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }

    public function streets(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        if (!$group->route_points) {
            return response()->json(['rev' => null, 'summary' => '', 'streets' => []]);
        }

        $streets = OsrmRouteService::streets($group->route_points);

        if ($streets === null) {
            return response()->json(['error' => 'نام خیابان‌ها الان در دسترس نیست.'], 503);
        }

        return response()->json([
            'rev' => $group->route_rev,
            'summary' => $streets['summary'],
            'streets' => $streets['streets'],
        ])->header('Cache-Control', 'no-store');
    }

    public function clear(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $group->forceFill([
            'route_rev' => null,
            'route_points' => null,
            'route_geom' => null,
            'route_distance' => null,
            'route_duration' => null,
            'route_set_by' => null,
            'route_set_name' => null,
            'route_set_at' => null,
        ])->save();

        return response()->json(['ok' => true, 'rev' => null]);
    }

    private function payload(Group $group, GroupMember $member, $unchanged = false)
    {
        return [
            'ok' => true,
            'rev' => $group->route_rev,
            'distance' => $group->route_distance,
            'duration' => $group->route_duration,
            'by' => $group->route_set_name,
            'at' => optional($group->route_set_at)->toIso8601String(),
            'unchanged' => $unchanged,
        ];
    }

    private function member(Request $request)
    {
        return GroupMember::find($request->session()->get('member_id'));
    }
}
