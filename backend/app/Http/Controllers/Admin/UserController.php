<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LocationHistoryPoint;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'created_at');
        $sort = in_array($sort, ['name', 'phone', 'created_at', 'location_history_min_distance'], true) ? $sort : 'created_at';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) > 100) {
            $q = mb_substr($q, 0, 100);
        }

        $columns = [
            'name' => 'LOWER(users.name)',
            'phone' => 'users.phone',
            'created_at' => 'users.created_at',
            'location_history_min_distance' => 'users.location_history_min_distance',
        ];

        $users = User::query()
            ->withCount(['groupMembers as accepted_groups_count' => function ($query) {
                $query->where('status', 'accepted');
            }])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', '%' . $q . '%')
                        ->orWhere('phone', 'like', '%' . $q . '%');
                });
            })
            // $columns[$sort] نام ستون تأییدشده و $dir فقط asc/desc است.
            ->orderByRaw($columns[$sort] . ' ' . $dir)
            ->paginate(30)
            ->withQueryString();

        return view('admin.users', [
            'users' => $users,
            'route' => 'admin.users',
            'columns' => ['name', 'phone', 'created_at', 'location_history_min_distance'],
            'sort' => $sort,
            'dir' => $dir,
            'q' => $q,
        ]);
    }

    public function show(Request $request, User $user)
    {
        $dates = LocationHistoryPoint::query()
            ->where('user_id', $user->id)
            ->selectRaw('DATE(recorded_at) as date, COUNT(*) as points')
            ->groupByRaw('DATE(recorded_at)')
            ->orderByDesc('date')
            ->get();

        $selectedDate = (string) $request->query('date', '');
        if ($selectedDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectedDate = '';
        }
        if ($selectedDate === '' && $dates->isNotEmpty()) {
            $selectedDate = (string) $dates->first()->date;
        }

        $routePoints = collect();
        if ($selectedDate !== '') {
            $start = Carbon::createFromFormat('Y-m-d', $selectedDate, config('app.timezone'))->startOfDay();
            $routePoints = LocationHistoryPoint::query()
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
        }

        $totalPoints = LocationHistoryPoint::where('user_id', $user->id)->count();
        $lastPoint = LocationHistoryPoint::where('user_id', $user->id)->latest('recorded_at')->first();

        return view('admin.user-show', [
            'user' => $user,
            'dates' => $dates,
            'selectedDate' => $selectedDate,
            'routePoints' => $routePoints,
            'totalPoints' => $totalPoints,
            'lastPoint' => $lastPoint,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'location_history_enabled_use_default' => 'required|boolean',
            'location_history_enabled' => 'nullable|boolean',
            'location_history_min_distance_use_default' => 'required|boolean',
            'location_history_min_distance' => 'nullable|integer|min:0|max:100000',
        ], [], [
            'name' => 'نام',
            'location_history_enabled' => 'وضعیت ذخیره موقعیت',
            'location_history_min_distance' => 'حداقل فاصله ذخیره موقعیت',
        ]);

        $data['location_history_enabled_use_default'] = (bool) $data['location_history_enabled_use_default'];
        $data['location_history_min_distance_use_default'] = (bool) $data['location_history_min_distance_use_default'];
        $data['location_history_enabled'] = $data['location_history_enabled_use_default']
            ? (bool) $user->location_history_enabled
            : (bool) ($data['location_history_enabled'] ?? false);
        $data['location_history_min_distance'] = $data['location_history_min_distance_use_default']
            ? (int) ($user->location_history_min_distance ?? 10)
            : (int) ($data['location_history_min_distance'] ?? 10);

        $user->update($data);

        return $this->relativeRedirect('/admin-trsguiv/users/' . $user->id)
            ->with('status', 'تنظیمات کاربر ذخیره شد.');
    }

    public function settings()
    {
        return view('admin.user-settings', [
            'totalUsers' => User::count(),
            'enabledUsers' => User::get()->filter(fn($u) => $u->effectiveLocationHistoryEnabled())->count(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'location_history_mode' => 'required|in:keep,default,enable,disable',
            'location_history_min_distance_mode' => 'required|in:keep,default,value',
            'location_history_min_distance' => 'nullable|integer|min:0|max:100000',
        ], [], [
            'location_history_mode' => 'وضعیت ذخیره موقعیت',
            'location_history_min_distance' => 'حداقل فاصله ذخیره موقعیت',
        ]);

        $updates = [];
        if ($data['location_history_mode'] === 'default') {
            $updates['location_history_enabled_use_default'] = true;
        } elseif ($data['location_history_mode'] === 'enable') {
            $updates['location_history_enabled_use_default'] = false;
            $updates['location_history_enabled'] = true;
        } elseif ($data['location_history_mode'] === 'disable') {
            $updates['location_history_enabled_use_default'] = false;
            $updates['location_history_enabled'] = false;
        }

        if ($data['location_history_min_distance_mode'] === 'default') {
            $updates['location_history_min_distance_use_default'] = true;
        } elseif ($data['location_history_min_distance_mode'] === 'value') {
            $updates['location_history_min_distance_use_default'] = false;
            $updates['location_history_min_distance'] = (int) ($data['location_history_min_distance'] ?? 10);
        }

        $count = 0;
        if ($updates !== []) {
            $count = User::query()->update($updates);
        }

        return $this->relativeRedirect('/admin-trsguiv/users/settings')
            ->with('status', $updates === []
                ? 'تغییری برای اعمال انتخاب نشده بود.'
                : 'تنظیمات ' . number_format($count) . ' کاربر به‌روزرسانی شد.');
    }
}
