<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $group->name }} — نقشه گروهی</title>
    <link rel="stylesheet" href="/vendor/leaflet/leaflet.css">
    <style>
        html, body { margin:0; height:100%; font-family:system-ui, sans-serif; }
        #bar { position:fixed; top:0; right:0; left:0; height:52px; z-index:1000; display:flex; align-items:center;
               gap:1rem; padding:0 1rem; background:#0f172a; color:#e2e8f0; box-sizing:border-box; }
        #bar .grow { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        #bar b { font-size:1.05rem; }
        #bar .pill { background:#1e293b; border:1px solid #334155; border-radius:999px; padding:.25rem .7rem; font-size:.85rem; white-space:nowrap; }
        #bar button { background:#7f1d1d; color:#fff; border:0; border-radius:8px; padding:.45rem .9rem; cursor:pointer; font-size:.9rem; }
        #map { position:absolute; top:52px; bottom:0; left:0; right:0; }
        #status { position:fixed; bottom:10px; left:10px; z-index:1000; background:rgba(15,23,42,.85); color:#cbd5e1;
                  padding:.35rem .7rem; border-radius:8px; font-size:.8rem; }
        /* فهرست اعضا: پایینِ راست نقشه، نام هر عضو با دایره‌ی هم‌رنگ دایره‌اش روی نقشه */
        #legend { position:fixed; bottom:32px; right:14px; z-index:900; width:168px; max-height:45vh; overflow:auto;
                  box-sizing:border-box; background:rgba(15,23,42,.9); border:1px solid #475569; border-radius:12px;
                  padding:.5rem .65rem; color:#fff; box-shadow:0 4px 14px rgba(0,0,0,.45); font-size:.85rem; }
        #legend .row { display:flex; align-items:center; gap:8px; padding:3px 0; }
        #legend .dot { width:12px; height:12px; border-radius:50%; flex:none; }
        #legend .row span:last-child { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    </style>
    @include("partials.pwa-head")
</head>
<body>
<div id="bar">
    <b>گروه: {{ $group->name }}</b>
    <span class="grow">شما: {{ $member->name }}</span>
    <span class="pill">اعضای فعال: <span id="count">0</span></span>
    <form method="POST" action="{{ route('exit', [], false) }}" style="margin:0">
        @csrf
        <button type="submit">خروج</button>
    </form>
</div>
<div id="map"></div>
<div id="legend"></div>
<div id="status">در حال انتظار برای موقعیت مکانی…</div>

<form id="exit-form" method="POST" action="{{ route('exit', [], false) }}" hidden>@csrf</form>

<script src="/vendor/leaflet/leaflet.js"></script>
<script>
    const SYNC_URL = @json(route('group.sync', $group, false));
    const CSRF = document.querySelector('#exit-form input[name="_token"]').value;
    const STATUS = document.getElementById('status');
    const COUNT = document.getElementById('count');
    const LEGEND = document.getElementById('legend');

    const map = L.map('map');
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    const markers = new Map();
    let myPos = null;
    let firstFit = true;

    function render(members) {
        members.forEach(m => {
            let entry = markers.get(m.id);
            if (!entry) {
                const circle = L.circleMarker([m.lat, m.lng], {
                    radius: 10, color: m.color, fillColor: m.color, fillOpacity: 0.85, weight: 2
                }).addTo(map);
                entry = { circle };
                markers.set(m.id, entry);
            }
            entry.circle.setLatLng([m.lat, m.lng]);
        });
        markers.forEach((entry, id) => {
            if (!members.some(m => m.id === id)) {
                map.removeLayer(entry.circle);
                markers.delete(id);
            }
        });
        renderLegend(members);
        if (members.length && firstFit) {
            firstFit = false;
            map.fitBounds(L.latLngBounds(members.map(m => [m.lat, m.lng])).pad(0.4));
        }
    }

    // نام‌ها با textContent درج می‌شوند تا ورودی کاربر هرگز به‌عنوان HTML اجرا نشود.
    function renderLegend(members) {
        LEGEND.textContent = '';
        if (!members.length) {
            LEGEND.textContent = 'هنوز کسی موقعیتش را ارسال نکرده است';
            return;
        }
        members.forEach(m => {
            const row = document.createElement('div');
            row.className = 'row';
            const dot = document.createElement('span');
            dot.className = 'dot';
            dot.style.background = m.color;
            const name = document.createElement('span');
            name.textContent = m.name;
            LEGEND.append(row);
            row.append(dot, name);
        });
    }

    let watching = false;
    function watchPosition() {
        if (watching) return;
        watching = true;
        if (!navigator.geolocation) {
            STATUS.textContent = 'مرورگر شما از موقعیت مکانی پشتیبانی نمی‌کند.';
            return;
        }
        navigator.geolocation.watchPosition(
            pos => {
                myPos = { lat: pos.coords.latitude, lng: pos.coords.longitude };
                sync();
            },
            err => { STATUS.textContent = 'خطا در دریافت موقعیت: ' + err.message; },
            { enableHighAccuracy: true, maximumAge: 4000, timeout: 10000 }
        );
    }

    let inFlight = false;
    async function sync() {
        if (inFlight || !myPos) return;
        inFlight = true;
        try {
            const res = await fetch(SYNC_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                body: JSON.stringify(myPos)
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            render(data.members);
            COUNT.textContent = data.active_count;
            STATUS.textContent = 'آخرین به‌روزرسانی: ' + new Date().toLocaleTimeString();
        } catch (e) {
            STATUS.textContent = 'خطا در همگام‌سازی: ' + e.message;
        } finally {
            inFlight = false;
        }
    }

    setInterval(() => {
        if (myPos) sync(); else watchPosition();
    }, 5000);

    watchPosition();
    map.setView([21.4735, 39.1832], 5);
</script>
    @include("partials.pwa-sw")
</body>
</html>
