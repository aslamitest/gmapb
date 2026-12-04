@extends('admin.layout')

@section('title', 'کاربر ' . $user->name)

@section('content')
    <h1>
        کاربر «{{ $user->name }}»
        <a href="{{ route('admin.users', [], false) }}" style="font-size:.85rem">(بازگشت به فهرست)</a>
    </h1>

    @if(session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(310px,1fr));gap:1rem;align-items:start">
        <table>
            <tbody>
                <tr><th>نام</th><td>{{ $user->name }}</td></tr>
                <tr><th>شماره تلفن</th><td>{{ $user->phone ?: '—' }}</td></tr>
                <tr><th>کد یکتا</th><td>{{ $user->unique_code }}</td></tr>
                <tr><th>وضعیت ثبت‌نام</th><td>
                    @if($user->phone_verified_at)
                        <span class="dot" style="background:#16a34a"></span> تایید شده
                    @else
                        <span class="dot" style="background:#f59e0b"></span> تایید نشده
                    @endif
                </td></tr>
                <tr><th>تاریخ ثبت‌نام</th><td>{{ $user->created_at ?: '—' }}</td></tr>
                <tr><th>تعداد نقاط ذخیره‌شده</th><td>{{ number_format($totalPoints) }}</td></tr>
                <tr><th>آخرین موقعیت ذخیره‌شده</th><td>
                    @if($lastPoint)
                        {{ number_format($lastPoint->lat, 5) }} , {{ number_format($lastPoint->lng, 5) }}
                        <span class="muted">({{ $lastPoint->recorded_at }})</span>
                    @else
                        —
                    @endif
                </td></tr>
            </tbody>
        </table>

        <form method="POST" action="{{ route('admin.users.update', $user, false) }}"
              style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:1rem">
            @csrf
            @method('PUT')
            <h2 style="font-size:1rem;margin:0 0 .8rem">تنظیمات کاربر</h2>

            <label for="name" style="display:block;margin:.5rem 0 .3rem;color:#94a3b8;font-size:.9rem">نام</label>
            <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required style="width:100%;box-sizing:border-box">
            @error('name')<div class="err">{{ $message }}</div>@enderror

            <label style="display:block;margin:.8rem 0 .3rem;color:#94a3b8;font-size:.9rem">ذخیره موقعیت</label>
            <select name="location_history_enabled_use_default" style="width:100%;box-sizing:border-box">
                <option value="1" @if((string) old('location_history_enabled_use_default', (int) $user->location_history_enabled_use_default) === '1') selected @endif>استفاده از پیشفرض</option>
                <option value="0" @if((string) old('location_history_enabled_use_default', (int) $user->location_history_enabled_use_default) === '0') selected @endif>سفارشی</option>
            </select>
            <select name="location_history_enabled" style="width:100%;box-sizing:border-box;margin-top:.4rem">
                <option value="1" @if((string) old('location_history_enabled', (int) $user->location_history_enabled) === '1') selected @endif>فعال</option>
                <option value="0" @if((string) old('location_history_enabled', (int) $user->location_history_enabled) === '0') selected @endif>غیرفعال</option>
            </select>

            <label style="display:block;margin:.8rem 0 .3rem;color:#94a3b8;font-size:.9rem">حداقل فاصله ذخیره موقعیت (متر)</label>
            <select name="location_history_min_distance_use_default" style="width:100%;box-sizing:border-box">
                <option value="1" @if((string) old('location_history_min_distance_use_default', (int) $user->location_history_min_distance_use_default) === '1') selected @endif>استفاده از پیشفرض</option>
                <option value="0" @if((string) old('location_history_min_distance_use_default', (int) $user->location_history_min_distance_use_default) === '0') selected @endif>سفارشی</option>
            </select>
            <input type="number" name="location_history_min_distance" min="0" max="100000"
                   value="{{ old('location_history_min_distance', $user->location_history_min_distance ?? 10) }}"
                   style="width:100%;box-sizing:border-box;margin-top:.4rem">
            <div class="muted" style="font-size:.75rem;margin-top:.3rem">مقدار موثر فعلی: {{ $user->effectiveLocationHistoryMinDistance() }} متر</div>

            <div style="margin-top:1rem">
                <button type="submit">ذخیره تنظیمات</button>
            </div>
        </form>
    </div>

    <h2 style="font-size:1rem;margin:1.4rem 0 .6rem">موقعیت‌های ذخیره‌شده و رسم مسیر</h2>

    @if($dates->isEmpty())
        <div class="muted">هنوز هیچ موقعیتی برای این کاربر ذخیره نشده است.</div>
    @else
        <div style="display:flex;gap:1rem;align-items:flex-start;flex-wrap:wrap">
            <div style="flex:0 0 210px;display:flex;flex-direction:column;gap:.4rem">
                <div class="muted" style="font-size:.8rem">تاریخ‌ها ({{ number_format($dates->count()) }} روز)</div>
                @foreach($dates as $day)
                    <a href="{{ route('admin.users.show', ['user' => $user, 'date' => $day->date], false) }}"
                       style="text-align:right;text-decoration:none;background:{{ $selectedDate === (string) $day->date ? '#2563eb' : '#1e293b' }};color:#e2e8f0;border:1px solid {{ $selectedDate === (string) $day->date ? '#2563eb' : '#334155' }};border-radius:8px;padding:.45rem .6rem;font-size:.82rem">
                        {{ $day->date }}
                        <span style="color:#cbd5e1;font-size:.75rem">— {{ number_format($day->points) }} نقطه</span>
                    </a>
                @endforeach
            </div>

            <div style="flex:1 1 420px;min-width:280px">
                @if($selectedDate !== '')
                    <div class="muted" style="font-size:.85rem;margin-bottom:.4rem">
                        مسیر تاریخ {{ $selectedDate }} — {{ number_format($routePoints->count()) }} نقطه
                        @if($routePoints->isEmpty())
                            (موقعیتی برای این روز ثبت نشده)
                        @endif
                    </div>
                @endif
                <div id="history-map" style="height:460px;border:1px solid #334155;border-radius:12px;background:#0f172a"></div>
            </div>
        </div>

        <link rel="stylesheet" href="/vendor/leaflet/leaflet.css">
        <script src="/vendor/leaflet/leaflet.js"></script>
        <script>
            (function () {
                const routePoints = @json($routePoints);
                const lastPoint = @json($lastPoint ? ['lat' => (float) $lastPoint->lat, 'lng' => (float) $lastPoint->lng] : null);
                const center = lastPoint ? [lastPoint.lat, lastPoint.lng] : [35.6892, 51.389];
                const map = L.map('history-map').setView(center, lastPoint ? 14 : 6);

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap'
                }).addTo(map);

                if (routePoints.length) {
                    const latlngs = routePoints.map(function (point) {
                        return [Number(point.lat), Number(point.lng)];
                    }).filter(function (point) {
                        return isFinite(point[0]) && isFinite(point[1]);
                    });

                    if (latlngs.length) {
                        L.polyline(latlngs, { color: '#f59e0b', weight: 4, opacity: .9 }).addTo(map);
                        L.circleMarker(latlngs[0], {
                            radius: 6, color: '#fff', weight: 2, fillColor: '#16a34a', fillOpacity: 1
                        }).addTo(map).bindPopup('شروع مسیر');
                        L.circleMarker(latlngs[latlngs.length - 1], {
                            radius: 6, color: '#fff', weight: 2, fillColor: '#dc2626', fillOpacity: 1
                        }).addTo(map).bindPopup('پایان مسیر');

                        if (latlngs.length === 1) map.setView(latlngs[0], 16);
                        else map.fitBounds(L.latLngBounds(latlngs).pad(0.2));
                    }
                }
            })();
        </script>
    @endif
@endsection
