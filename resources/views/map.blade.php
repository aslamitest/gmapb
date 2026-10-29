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
        #bar button.ghost { background:#1e293b; border:1px solid #334155; color:#e2e8f0; }
        #map { position:absolute; top:52px; bottom:0; left:0; right:0; }
        #status { position:fixed; bottom:10px; left:10px; z-index:1000; background:rgba(15,23,42,.85); color:#cbd5e1;
                  padding:.35rem .7rem; border-radius:8px; font-size:.8rem; }
        /* فهرست اعضا: پایینِ راست نقشه، نام هر عضو با دایره‌ی هم‌رنگ دایره‌اش روی نقشه */
        #legend { position:fixed; bottom:32px; right:14px; z-index:900; width:210px; max-height:38vh; overflow:auto;
                  box-sizing:border-box; background:rgba(15,23,42,.9); border:1px solid #475569; border-radius:12px;
                  padding:.5rem .65rem; color:#fff; box-shadow:0 4px 14px rgba(0,0,0,.45); font-size:.85rem; }
        #legend .row { display:flex; align-items:center; gap:8px; padding:3px 0; }
        #legend .dot { width:12px; height:12px; border-radius:50%; flex:none; }
        #legend .row span:nth-child(2) { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        #legend .meta { margin-inline-start:auto; color:#94a3b8; font-size:.72rem; white-space:nowrap; }
        #legend .meta.off { color:#fca5a5; }
        /* پنل مسیر: بالایِ راست، همان استایل پنل اعضا؛ سرآیند آن یک دکمه‌ی باز/بسته است */
        #route { position:fixed; top:64px; right:14px; z-index:900; width:200px; box-sizing:border-box;
                 background:rgba(15,23,42,.9); border:1px solid #475569; border-radius:12px;
                 color:#fff; box-shadow:0 4px 14px rgba(0,0,0,.45); font-size:.85rem; overflow:hidden; }
        #route-toggle { display:flex; align-items:center; gap:.4rem; width:100%; box-sizing:border-box;
                        padding:.5rem .65rem; background:transparent; border:0; color:#fff;
                        font-family:inherit; font-size:.85rem; cursor:pointer; text-align:start; }
        #route-toggle .ttl { font-weight:600; flex:none; }
        #route-toggle .rsum { color:#94a3b8; font-size:.72rem; min-width:0; overflow:hidden; text-overflow:ellipsis;
                              white-space:nowrap; margin-inline-start:auto; }
        #route-toggle .caret { flex:none; width:7px; height:7px; border-right:2px solid #94a3b8;
                               border-bottom:2px solid #94a3b8; transform:rotate(45deg);
                               transition:transform .15s ease; margin-inline-start:.2rem; }
        #route .btns { display:flex; gap:6px; margin-bottom:.4rem; }
        #route .btns button { flex:1; background:#1e293b; color:#e2e8f0; border:1px solid #334155; border-radius:8px;
                        padding:.4rem .3rem; cursor:pointer; font-size:.76rem; font-family:inherit; }
        #route .btns button.on { background:#2563eb; border-color:#2563eb; color:#fff; }
        #route .btns button.primary { background:#2563eb; border-color:#2563eb; color:#fff; }
        #route .btns button:disabled { opacity:.45; cursor:default; }
        #route .mut { color:#94a3b8; font-size:.76rem; margin-bottom:.4rem; line-height:1.5; }
        #route-body { padding:0 .65rem .5rem; }
        /* بسته: فقط سرآیند می‌ماند و خلاصه‌ی مسیر در همان نوار نمایش داده می‌شود. */
        #route.collapsed { width:auto; max-width:70vw; }
        #route.collapsed #route-body { display:none; }
        #route.collapsed #route-toggle { padding:.45rem .6rem; }
        #route.collapsed .rsum { display:inline; }
        #route:not(.collapsed) .rsum { display:none; }
        #route:not(.collapsed) #route-toggle .caret { margin-inline-start:auto; }
        #route.collapsed #route-toggle .caret { transform:rotate(-135deg); }
        #streets { margin-top:.3rem; max-height:26vh; overflow:auto; }
        #streets .strow { display:flex; gap:6px; align-items:baseline; padding:2px 0; font-size:.78rem; }
        #streets .strow .nm { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        #streets .strow .ds { margin-inline-start:auto; color:#94a3b8; font-size:.72rem; white-space:nowrap; }
    </style>
    @include("partials.pwa-head")
</head>
<body>
<div id="bar">
    <b>گروه: {{ $group->name }}</b>
    <span class="grow">شما: {{ $member->name }}</span>
    <span class="pill">اعضای فعال: <span id="count">0</span></span>
    <button type="button" id="show-route" class="ghost">نمایش مسیر</button>
    <form method="POST" action="{{ route('exit', [], false) }}" style="margin:0">
        @csrf
        <button type="submit">خروج</button>
    </form>
</div>
<div id="map"></div>
<div id="route">
    <button type="button" id="route-toggle" aria-expanded="true" aria-controls="route-body">
        <span class="ttl">مسیر گروه</span>
        <span class="rsum" id="route-sum"></span>
        <span class="caret" aria-hidden="true"></span>
    </button>
    <div id="route-body">
        <div class="btns">
            <button type="button" id="pick-origin">مبدأ</button>
            <button type="button" id="pick-dest">مقصد</button>
            <button type="button" id="pick-waypoint">نقطهٔ میانی</button>
        </div>
        <div class="btns">
            <button type="button" id="use-my-pos">از موقعیت من</button>
            <button type="button" id="reset-pending">پاک کردن انتخاب</button>
        </div>
        <div class="mut" id="pending-info">برای شروع، «مبدأ» را بزنید و روی نقشه کلیک کنید.</div>
        <div class="btns">
            <button type="button" id="save-route" class="primary">ثبت مسیر</button>
            <button type="button" id="clear-route">حذف مسیر گروه</button>
        </div>
        <div class="mut" id="routeinfo">هنوز مسیری ثبت نشده است.</div>
        <div class="btns">
            <button type="button" id="toggle-onroute">اعضا روی مسیر</button>
            <button type="button" id="show-streets">خیابان‌های مسیر</button>
        </div>
        <div id="streets"></div>
    </div>
</div>
<div id="legend"></div>
<div id="status">در حال انتظار برای موقعیت مکانی…</div>

<form id="exit-form" method="POST" action="{{ route('exit', [], false) }}" hidden>@csrf</form>

<script src="/vendor/leaflet/leaflet.js"></script>
<script>
    const SYNC_URL = @json(route('group.sync', $group, false));
    const ROUTE_STORE_URL = @json(route('group.route.store', $group, false));
    const ROUTE_GEOM_URL = @json(route('group.route.geometry', $group, false));
    const ROUTE_STREETS_URL = @json(route('group.route.streets', $group, false));
    const ROUTE_CLEAR_URL = @json(route('group.route.clear', $group, false));
    const CSRF = document.querySelector('#exit-form input[name="_token"]').value;
    const STATUS = document.getElementById('status');
    const COUNT = document.getElementById('count');
    const LEGEND = document.getElementById('legend');
    const PENDING_INFO = document.getElementById('pending-info');
    const ROUTE_INFO = document.getElementById('routeinfo');
    const ROUTE_SUM = document.getElementById('route-sum');
    const ROUTE_PANEL = document.getElementById('route');
    const ROUTE_TOGGLE = document.getElementById('route-toggle');
    const STREETS_LIST = document.getElementById('streets');

    const map = L.map('map');
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    const markers = new Map();
    let myPos = null;
    let firstFit = true;
    let lastMembers = [];

    function render(members) {
        lastMembers = members;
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
        computePlacements();
        renderOverlay();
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
        if (placements.size) {
            members = members.slice().sort((a, b) => alongOf(a) - alongOf(b));
        }
        members.forEach(m => {
            const row = document.createElement('div');
            row.className = 'row';
            const dotEl = document.createElement('span');
            dotEl.className = 'dot';
            dotEl.style.background = m.color;
            const name = document.createElement('span');
            name.textContent = m.name;
            row.append(dotEl, name);

            const at = placements.get(m.id);
            if (at) {
                const meta = document.createElement('span');
                meta.className = 'meta' + (at.offset > OFF_ROUTE_M ? ' off' : '');
                meta.textContent = at.offset > OFF_ROUTE_M
                    ? 'خارج از مسیر'
                    : faNum(at.along / 1000, 1) + ' از ' + faNum(routeIndex.total / 1000, 1) + ' کیلومتر';
                row.append(meta);
            }

            LEGEND.append(row);
        });
    }

    /* ------------------------------------------------------------------
       مسیر گروه: نقاط را کاربر با کلیک روی نقشه انتخاب می‌کند، سرور
       هندسه را از سرویس مسیریابی می‌گیرد و فقط شماره‌ی نسخه (rev) در هر
       همگام‌سازی می‌آید؛ هندسه در یک درخواست شرطی جدا خوانده می‌شود.
       ------------------------------------------------------------------ */
    const ROUTE_COLOR = '#2563eb', ORIGIN_COLOR = '#16a34a', DEST_COLOR = '#7f1d1d', WAY_COLOR = '#94a3b8';
    const routeLayer = L.layerGroup().addTo(map);
    const onRouteLayer = L.layerGroup().addTo(map);
    const pickLayer = L.layerGroup().addTo(map);
    let routeRev = null;
    // rev ای که واقعاً روی نقشه رسم شده؛ فقط همین به سرور گفته می‌شود تا ۳۰۴ بگیریم.
    let drawnRev = null;
    let pending = { origin: null, dest: null, waypoints: [] };
    let picking = null;
    let saving = false;

    // تلاش دوباره‌ی محدود برای هندسه‌ی مسیر: یک خرابی گذرای سرویس مسیریابی نباید
    // مسیر را برای همیشه بی‌خط روی نقشه نگه دارد.
    const ROUTE_RETRY_DELAYS = [3000, 8000, 15000, 30000, 60000];
    let routeRetryTimer = null;
    let routeRetryStep = 0;

    const ROUTE_KEY = 'gmap.route.' + @json($group->id);
    const POS_KEY = 'gmap.pos.' + @json($group->id);
    const OUTBOX_KEY = 'gmap.outbox.' + @json($group->id);
    const ONROUTE_KEY = 'gmap.onroute.' + @json($group->id);
    const STREETS_KEY = 'gmap.streets.' + @json($group->id);
    const PANEL_KEY = 'gmap.routepanel.' + @json($group->id);

    function lsGet(key) {
        try { return JSON.parse(localStorage.getItem(key)); } catch (e) { return null; }
    }
    function lsSet(key, value) {
        try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* حالت خصوصی یا پر شدن حافظه */ }
    }
    function lsDel(key) {
        try { localStorage.removeItem(key); } catch (e) { }
    }

    // منوی «مسیر گروه» باز/بسته می‌شود و انتخاب کاربر در حافظه‌ی مرورگر می‌ماند،
    // چون روی موبایل همین پنل نیمی از نقشه را می‌پوشاند.
    function setRoutePanel(open) {
        ROUTE_PANEL.classList.toggle('collapsed', !open);
        ROUTE_TOGGLE.setAttribute('aria-expanded', open ? 'true' : 'false');
        lsSet(PANEL_KEY, open);
    }

    ROUTE_TOGGLE.addEventListener('click', () => setRoutePanel(ROUTE_PANEL.classList.contains('collapsed')));

    function orderedPending() {
        return [pending.origin, ...pending.waypoints, pending.dest].filter(p => p !== null);
    }

    function dot(latlng, color, radius) {
        return L.circleMarker(latlng, {
            radius: radius, color: color, fillColor: color, fillOpacity: 1, weight: 2
        });
    }

    function drawPending() {
        pickLayer.clearLayers();
        const list = orderedPending();

        list.forEach((p, i) => {
            const color = i === 0 ? ORIGIN_COLOR : (i === list.length - 1 && pending.dest ? DEST_COLOR : WAY_COLOR);
            pickLayer.addLayer(dot([p.lat, p.lng], color, 7));
        });

        if (pending.origin && pending.dest) {
            pickLayer.addLayer(L.polyline(list.map(p => [p.lat, p.lng]), {
                color: WAY_COLOR, weight: 4, opacity: .8, dashArray: '4,7'
            }));
        }

        renderPendingInfo();
    }

    function renderPendingInfo() {
        const parts = [];
        parts.push(pending.origin ? 'مبدأ انتخاب شد' : 'مبدأ: انتخاب نشده');
        if (pending.waypoints.length) parts.push('نقطهٔ میانی: ' + faNum(pending.waypoints.length));
        parts.push(pending.dest ? 'مقصد انتخاب شد' : 'مقصد: انتخاب نشده');
        PENDING_INFO.textContent = picking
            ? 'روی نقشه کلیک کنید… (' + pickingLabel(picking) + ')'
            : parts.join(' · ');

        document.getElementById('save-route').disabled = !(pending.origin && pending.dest) || saving;
    }

    function pickingLabel(mode) {
        return mode === 'origin' ? 'انتخاب مبدأ' : (mode === 'dest' ? 'انتخاب مقصد' : 'افزودن نقطهٔ میانی');
    }

    function setPicking(mode) {
        picking = picking === mode ? null : mode;
        ['origin', 'dest', 'waypoint'].forEach(m => {
            document.getElementById('pick-' + m).classList.toggle('on', picking === m);
        });
        renderPendingInfo();
    }

    map.on('click', e => {
        if (!picking) return;
        const point = { lat: +e.latlng.lat.toFixed(5), lng: +e.latlng.lng.toFixed(5) };

        if (picking === 'origin') pending.origin = point;
        else if (picking === 'dest') pending.dest = point;
        else if (orderedPending().length < 9) pending.waypoints.push(point);

        drawPending();
    });

    document.getElementById('pick-origin').addEventListener('click', () => setPicking('origin'));
    document.getElementById('pick-dest').addEventListener('click', () => setPicking('dest'));
    document.getElementById('pick-waypoint').addEventListener('click', () => setPicking('waypoint'));
    document.getElementById('reset-pending').addEventListener('click', () => {
        pending = { origin: null, dest: null, waypoints: [] };
        picking = null;
        ['origin', 'dest', 'waypoint'].forEach(m => document.getElementById('pick-' + m).classList.remove('on'));
        drawPending();
    });
    document.getElementById('use-my-pos').addEventListener('click', () => {
        if (!myPos) {
            PENDING_INFO.textContent = 'موقعیت شما هنوز مشخص نشده است.';
            return;
        }
        const point = { lat: +myPos.lat.toFixed(5), lng: +myPos.lng.toFixed(5) };
        if (!pending.origin) pending.origin = point;
        else if (!pending.dest) pending.dest = point;
        else if (orderedPending().length < 9) pending.waypoints.push(point);
        drawPending();
    });
    document.getElementById('show-route').addEventListener('click', () => {
        setRoutePanel(true);
        if (routeLayer.getBounds().isEmpty()) return;
        map.fitBounds(routeLayer.getBounds().pad(0.2));
    });

    document.getElementById('save-route').addEventListener('click', async () => {
        if (saving) return;
        saving = true;
        renderPendingInfo();

        try {
            const res = await fetch(ROUTE_STORE_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                body: JSON.stringify({ points: orderedPending() })
            });
            const data = await res.json().catch(() => ({}));

            if (!res.ok) {
                ROUTE_INFO.textContent = data.error
                    || (res.status === 419 || res.status === 401 ? 'نشست شما تمام شده — صفحه را دوباره باز کنید.' : 'ثبت مسیر ممکن نشد.');
                return;
            }

            pending = { origin: null, dest: null, waypoints: [] };
            picking = null;
            ['origin', 'dest', 'waypoint'].forEach(m => document.getElementById('pick-' + m).classList.remove('on'));
            drawPending();

            renderRouteInfo(data);
            routeRev = data.rev;
            resetRouteRetry();
            loadRoute();
        } catch (e) {
            ROUTE_INFO.textContent = 'برای ثبت مسیر به اینترنت نیاز دارید.';
        } finally {
            saving = false;
            renderPendingInfo();
        }
    });

    document.getElementById('clear-route').addEventListener('click', async () => {
        try {
            const res = await fetch(ROUTE_CLEAR_URL, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' }
            });
            if (!res.ok) return;
            clearRoute();
            ROUTE_INFO.textContent = 'مسیر حذف شد.';
        } catch (e) {
            ROUTE_INFO.textContent = 'برای حذف مسیر به اینترنت نیاز دارید.';
        }
    });

    // مسیر را رسم می‌کند و برمی‌گرداند که آیا هندسه‌ی خیابانی واقعاً آمده بود یا نه.
    function drawRoute(route) {
        const hasGeom = !!(route.coords && route.coords.length >= 2);
        const endpoints = route.points || route.coords;
        if (!endpoints || endpoints.length < 2) return false;

        const next = [];
        // بی‌هندسه، خط راست نقطه‌چین رسم نمی‌شود: آن «مسیر» نیست و مسیر حرکت را نشان نمی‌دهد.
        if (hasGeom) {
            next.push(L.polyline(route.coords, { color: ROUTE_COLOR, weight: 5, opacity: .85 }));
        }

        next.push(dot([endpoints[0][0], endpoints[0][1]], ORIGIN_COLOR, 8));
        for (let i = 1; i < endpoints.length - 1; i++) {
            next.push(dot([endpoints[i][0], endpoints[i][1]], WAY_COLOR, 6));
        }
        next.push(dot([endpoints[endpoints.length - 1][0], endpoints[endpoints.length - 1][1]], DEST_COLOR, 8));

        // تعویض یک‌باره، تا خط مسیر هرگز نیمه‌رسمیده دیده نشود.
        routeLayer.clearLayers();
        next.forEach(layer => routeLayer.addLayer(layer));

        routeIndex = hasGeom ? indexRoute(route.coords) : null;
        computePlacements();
        renderOverlay();

        return hasGeom;
    }

    /* ------------------------------------------------------------------
       عضو روی مسیر: نزدیک‌ترین نقطه‌ی خط مسیر با حساب و تقریب مختصات
       مستطیلی (equirectangular) در متر محاسبه می‌شود. همه‌ی این کارها
       محلی است و هیچ درخواستی به سرور اضافه نمی‌کند.
       ------------------------------------------------------------------ */
    const EARTH_R = 6371000, OFF_ROUTE_M = 200, CONNECTOR_M = 30;
    // روشن‌کردن این نمایش فقط یک انتخاب ظاهری است و در حافظه‌ی مرورگر می‌ماند.
    let showOnRoute = lsGet(ONROUTE_KEY) === true;
    let routeIndex = null;
    let placements = new Map();

    function indexRoute(coords) {
        const kx = Math.cos(coords[0][0] * Math.PI / 180) * Math.PI / 180 * EARTH_R;
        const ky = Math.PI / 180 * EARTH_R;
        const pts = coords.map(c => [c[1] * kx, c[0] * ky]);
        const cum = [0];
        for (let i = 1; i < pts.length; i++) {
            cum.push(cum[i - 1] + Math.hypot(pts[i][0] - pts[i - 1][0], pts[i][1] - pts[i - 1][1]));
        }
        return { pts, cum, kx, ky, total: cum[cum.length - 1] };
    }

    function projectOnRoute(lat, lng) {
        const { pts, cum, kx, ky } = routeIndex;
        const px = lng * kx, py = lat * ky;
        let best = null;

        for (let i = 0; i < pts.length - 1; i++) {
            const ax = pts[i][0], ay = pts[i][1];
            const dx = pts[i + 1][0] - ax, dy = pts[i + 1][1] - ay;
            const len2 = dx * dx + dy * dy;
            const t = len2 ? Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / len2)) : 0;
            const cx = ax + dx * t, cy = ay + dy * t;
            const offset = Math.hypot(px - cx, py - cy);

            if (!best || offset < best.offset) {
                best = {
                    offset,
                    along: cum[i] + Math.sqrt(len2) * t,
                    latlng: [cy / ky, (kx ? cx / kx : lng)]
                };
            }
        }

        return best;
    }

    function computePlacements() {
        placements = new Map();
        if (!showOnRoute || !routeIndex) return;
        lastMembers.forEach(m => placements.set(m.id, projectOnRoute(m.lat, m.lng)));
    }

    function alongOf(member) {
        const at = placements.get(member.id);
        return at ? at.along : 0;
    }

    function renderOverlay() {
        renderLegend(lastMembers);
        onRouteLayer.clearLayers();
        if (!showOnRoute || !routeIndex) return;

        lastMembers.forEach(m => {
            const at = placements.get(m.id);
            if (!at) return;

            if (at.offset > CONNECTOR_M) {
                onRouteLayer.addLayer(L.polyline([[m.lat, m.lng], at.latlng], {
                    color: m.color, weight: 1.5, opacity: .8, dashArray: '2,5'
                }));
            }

            const label = document.createElement('div');
            label.textContent = at.offset > OFF_ROUTE_M
                ? m.name + ' — خارج از مسیر (' + faNum(at.offset) + ' متر)'
                : m.name + ' — ' + faNum(at.along / 1000, 1) + ' کیلومتر';
            onRouteLayer.addLayer(dot(at.latlng, m.color, 6).bindTooltip(label));
        });
    }

    document.getElementById('toggle-onroute').addEventListener('click', () => {
        showOnRoute = !showOnRoute;
        lsSet(ONROUTE_KEY, showOnRoute);
        document.getElementById('toggle-onroute').classList.toggle('on', showOnRoute);
        computePlacements();
        renderOverlay();
    });

    /* نام خیابان‌ها یک بار برای هر نسخه‌ی مسیر از سرور خوانده و در حافظه‌ی
       مرورگر می‌ماند؛ باز و بسته کردن فهرست دیگر درخواستی نمی‌فرستد. */
    let streetsVisible = false;

    function renderStreets(data) {
        STREETS_LIST.textContent = '';
        if (data.error) {
            STREETS_LIST.textContent = data.error;
            return;
        }
        if (data.summary) {
            const head = document.createElement('div');
            head.className = 'mut';
            head.textContent = data.summary;
            STREETS_LIST.append(head);
        }
        (data.streets || []).forEach(s => {
            const row = document.createElement('div');
            row.className = 'strow';
            const nm = document.createElement('span');
            nm.className = 'nm';
            nm.textContent = s.name;
            const ds = document.createElement('span');
            ds.className = 'ds';
            ds.textContent = s.distance >= 1000 ? faNum(s.distance / 1000, 1) + ' کیلومتر' : faNum(s.distance) + ' متر';
            row.append(nm, ds);
            STREETS_LIST.append(row);
        });
    }

    async function loadStreets() {
        const cached = lsGet(STREETS_KEY);
        if (cached && cached.rev && cached.rev === routeRev) {
            renderStreets(cached);
            return;
        }

        STREETS_LIST.textContent = 'در حال دریافت نام خیابان‌ها…';
        try {
            const res = await fetch(ROUTE_STREETS_URL, { headers: { 'Accept': 'application/json' } });
            const data = await res.json().catch(() => ({}));

            if (res.status === 419 || res.status === 401) {
                renderStreets({ error: 'نشست شما تمام شده — صفحه را دوباره باز کنید.' });
                return;
            }
            if (!res.ok || !data.rev) {
                renderStreets({ error: data.error || 'نام خیابان‌ها در دسترس نیست.' });
                return;
            }

            lsSet(STREETS_KEY, data);
            renderStreets(data);
        } catch (e) {
            renderStreets({ error: 'برای دریافت نام خیابان‌ها به اینترنت نیاز دارید.' });
        }
    }

    document.getElementById('show-streets').addEventListener('click', () => {
        streetsVisible = !streetsVisible;
        document.getElementById('show-streets').classList.toggle('on', streetsVisible);
        STREETS_LIST.textContent = '';

        if (!streetsVisible) return;
        if (!routeRev) {
            STREETS_LIST.textContent = 'هنوز مسیری ثبت نشده است.';
            return;
        }
        loadStreets();
    });

    function faNum(value, digits) {
        try {
            return new Intl.NumberFormat('fa-IR', { maximumFractionDigits: digits || 0 }).format(value);
        } catch (e) {
            return String(value);
        }
    }

    function renderRouteInfo(info, waiting) {
        ROUTE_INFO.textContent = '';
        if (!info || !info.rev) {
            ROUTE_INFO.textContent = 'هنوز مسیری ثبت نشده است.';
            ROUTE_SUM.textContent = '';
            return;
        }

        const bits = [];
        if (info.by) {
            bits.push('مسیر توسط: ' + info.by + (info.at ? ' — ' + new Date(info.at).toLocaleTimeString('fa-IR') : ''));
        }
        if (info.distance) bits.push(faNum(info.distance / 1000, 1) + ' کیلومتر');
        if (info.duration) bits.push(faNum(Math.round(info.duration / 60)) + ' دقیقه');

        const waitingRoute = waiting === undefined ? !!info.direct : waiting;
        if (waitingRoute) bits.push(routeRetryDone()
            ? 'مسیریابی انجام نشد؛ مسیر را دوباره ثبت کنید یا صفحه را تازه کنید.'
            : 'در حال آماده‌سازی مسیر…');

        bits.forEach(text => {
            const line = document.createElement('div');
            line.textContent = text;
            ROUTE_INFO.append(line);
        });

        // خلاصه‌ی یک‌خطی برای نوار سرآیند، که فقط وقتی پنل بسته است دیده می‌شود.
        if (waitingRoute) {
            ROUTE_SUM.textContent = routeRetryDone() ? 'مسیریابی انجام نشد' : 'در حال آماده‌سازی…';
        } else {
            const sum = [];
            if (info.distance) sum.push(faNum(info.distance / 1000, 1) + ' کیلومتر');
            if (info.duration) sum.push(faNum(Math.round(info.duration / 60)) + ' دقیقه');
            ROUTE_SUM.textContent = sum.join(' · ');
        }
    }

    function routeRetryDone() {
        return routeRetryStep >= ROUTE_RETRY_DELAYS.length && routeRetryTimer === null;
    }

    function resetRouteRetry() {
        if (routeRetryTimer !== null) {
            clearTimeout(routeRetryTimer);
            routeRetryTimer = null;
        }
        routeRetryStep = 0;
    }

    function scheduleRouteRetry() {
        if (routeRetryTimer !== null || routeRetryStep >= ROUTE_RETRY_DELAYS.length) return;

        routeRetryTimer = setTimeout(() => {
            routeRetryTimer = null;
            routeRetryStep++;
            loadRoute();
        }, ROUTE_RETRY_DELAYS[routeRetryStep]);
    }

    async function loadRoute() {
        try {
            const res = await fetch(ROUTE_GEOM_URL + '?rev=' + encodeURIComponent(drawnRev || ''), {
                headers: { 'Accept': 'application/json' }
            });
            if (res.status === 304) {
                resetRouteRetry();
                return;
            }
            if (!res.ok) {
                scheduleRouteRetry();
                return;
            }

            const route = await res.json();
            if (!route.rev) {
                clearRoute();
                return;
            }

            const drawn = drawRoute(route);
            routeRev = route.rev;
            lsSet(ROUTE_KEY, route);
            renderRouteInfo(route, !drawn);

            if (drawn) {
                drawnRev = route.rev;
                resetRouteRetry();
                if (streetsVisible) loadStreets();
            } else {
                // هندسه نیامده: drawnRev خالی می‌ماند تا درخواست بعدی پاسخ کامل بگیرد.
                scheduleRouteRetry();
            }
        } catch (e) {
            // آفلاین: همان چیزی که از localStorage بازیابی شده روی نقشه می‌ماند.
            scheduleRouteRetry();
        }
    }

    function clearRoute() {
        routeRev = null;
        drawnRev = null;
        routeIndex = null;
        placements = new Map();
        resetRouteRetry();
        routeLayer.clearLayers();
        onRouteLayer.clearLayers();
        lsDel(ROUTE_KEY);
        lsDel(STREETS_KEY);
        STREETS_LIST.textContent = '';
        renderLegend(lastMembers);
    }

    // قبل از اولین همگام‌سازی، مسیر و موقعیت آخر را از حافظه‌ی مرورگر برمی‌داریم.
    function hydrate() {
        document.getElementById('toggle-onroute').classList.toggle('on', showOnRoute);
        setRoutePanel(lsGet(PANEL_KEY) !== false);

        const stored = lsGet(ROUTE_KEY);
        if (stored && stored.rev) {
            routeRev = stored.rev;
            // drawnRev فقط وقتی پر می‌شود که هندسه واقعاً رسم شده باشد، وگرنه ۳۰۴ باعث
            // می‌شود مسیرِ بی‌هندسه تا ابد همین‌طور بماند.
            const drawn = drawRoute(stored);
            renderRouteInfo(stored, !drawn);
            if (drawn) drawnRev = stored.rev;
            else scheduleRouteRetry();
        }
        const lastPos = lsGet(POS_KEY);
        if (lastPos && typeof lastPos.lat === 'number') myPos = lastPos;
        drawPending();
    }

    let lastOkAt = 0;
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
            if (!res.ok) {
                if (res.status === 419 || res.status === 401) {
                    STATUS.textContent = 'نشست شما تمام شده — بعد از اتصال مجدد صفحه را دوباره باز کنید.';
                    clearInterval(tick);
                    return;
                }
                throw new Error('HTTP ' + res.status);
            }
            const data = await res.json();
            render(data.members);

            lsSet(POS_KEY, myPos);
            lsDel(OUTBOX_KEY);
            lastOkAt = Date.now();
            COUNT.textContent = data.active_count;
            markStale(false);

            renderRouteInfo(data.route);
            if (data.route && data.route.rev !== routeRev) {
                routeRev = data.route.rev;
                loadRoute();
            } else if (!data.route && routeRev !== null) {
                clearRoute();
            }

            STATUS.textContent = 'آخرین به‌روزرسانی: ' + new Date().toLocaleTimeString();
        } catch (e) {
            // سرور فقط آخرین موقعیت هر عضو را نگه می‌دارد، پس صف هم فقط تازه‌ترین
            // نقطه را نگه می‌دارد: ارسال تاریخچه‌ی موقعیت‌های بی‌فایده کار سرور را بالا می‌برد.
            lsSet(OUTBOX_KEY, { lat: myPos.lat, lng: myPos.lng, at: Date.now() });
            STATUS.textContent = 'آفلاین — موقعیت ارسال نشده، پس از اتصال فرستاده می‌شود.';
            markStale(true);
        } finally {
            inFlight = false;
        }
    }

    function markStale(stale) {
        markers.forEach(entry => {
            entry.circle.setStyle(stale ? { fillOpacity: .3, opacity: .5 } : { fillOpacity: .85, opacity: 1 });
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

    window.addEventListener('online', () => { sync(); if (routeRev) loadRoute(); });
    window.addEventListener('offline', () => { STATUS.textContent = 'اتصال اینترنت قطع شده است.'; markStale(true); });

    const tick = setInterval(() => {
        if (myPos) sync(); else watchPosition();
        // داده‌ی روی نقشه بیش از پنجره‌ی فعالیت سرور (۲۰ ثانیه) قدیمی شده است.
        if (lastOkAt && Date.now() - lastOkAt > 20000) markStale(true);
    }, 5000);

    hydrate();
    watchPosition();
    map.setView([21.4735, 39.1832], 5);
</script>
    @include("partials.pwa-sw")
</body>
</html>
