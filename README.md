# Group Map — نقشه‌ی گروهی

A small realtime-ish "where is everyone" web app. Members join a named group with a shared
confirmation code, and every member's phone/PC position is posted to the server every 5
seconds; the server answers with the positions of all currently active members, which are
drawn as coloured circles on an OpenStreetMap view. The interface is Persian and RTL.

No framework-side build step and no JavaScript bundler: Blade views, vanilla ES2017, and a
locally vendored copy of Leaflet. A group can also have a **route** — origin, destination and
waypoints picked on the map, resolved to real road geometry by the server and shown to every member.

Stack: Laravel 8.83 on PHP 8.3, SQLite, Blade, Leaflet 1.9.4 (`public/vendor/leaflet/`),
OpenStreetMap tile layer.

## شرح پروژه

این یک **نقشهٔ گروهیِ زنده** است: چند نفر در یک گروه دور هم جمع می‌شوند و هرکدام در هر لحظه
می‌بیند بقیه کجا هستند. هر کاربر با **شمارهٔ تلفن و رمز عبور** ثبت‌نام می‌کند، شماره‌اش را با کد
پیامک تأیید می‌کند و سپس می‌تواند گروه بسازد یا با دعوت سازندهٔ گروه به آن اضافه شود.

صفحهٔ اول مهمان را به **ورود/ثبت‌نام** می‌فرستد و پس از ورود، نقشه با موقعیت فعلی باز می‌شود.
سازندهٔ گروه می‌تواند با شمارهٔ تلفن عضو دعوت کند؛ دعوت‌ها در منوی نقشه تأیید یا رد می‌شوند. هر گروه
یک **سازنده** دارد و فقط او می‌تواند اعضا را دعوت/حذف کند و **مسیر گروه** را ثبت یا پاک کند. نقشه:

- موقعیت هر عضو را با یک **دایرهٔ هم‌رنگِ ثابت** به‌همراه نام خودش روی نقشه نشان می‌دهد؛
- هر **۵ ثانیه** موقعیت شما را به سرور می‌فرستد و در همان پاسخ موقعیت همهٔ اعضا را برمی‌گرداند —
  پس یک درخواست هم‌زمان هم *ارسال* است، هم *دریافت*، هم ضربانِ اتصال؛
- عضو غیرفعال را از نقشه برمی‌دارد: اگر دو چرخش پیاپی (۲۰ ثانیه) از کسی خبری نشود، دیگر «فعال»
  نیست و شمارندهٔ بالای صفحه هم کم می‌شود؛
- در نوار بالا نام گروه، نام خودتان، تعداد اعضای فعال و دکمهٔ **خروج** را دارد؛
- دکمهٔ **موقعیت من** در پایینِ چپِ نقشه دید کاربر را روی خودش قفل می‌کند: تا وقتی پر است با
  هر موقعیت تازه نقشه جابه‌جا می‌شود تا کاربر وسط صفحه بماند، و اگر خودش نقشه را بکشد
  خودکار خالی می‌شود.

روی همان نقشه می‌توان **مسیر گروه** را هم ساخت: مبدأ و مقصد (و تا هفت نقطهٔ میانی) را با کلیک روی
نقشه انتخاب می‌کنید، سرور آن را به هندسهٔ واقعی خیابان‌ها تبدیل می‌کند و خط مسیر به همهٔ اعضای گروه
نشان داده می‌شود. همراهش دو چیز دیگر هم هست: فهرست **خیابان‌های مسیر** و **اعضا روی مسیر** که
می‌گوید هرکس چند کیلومتر از مسیر را رفته یا چقدر از آن دور است. کنترل‌های این بخش داخل پنل
جمع‌شوندهٔ **مسیر گروه** هستند، تا وقتی لازمشان ندارید روی موبایل نصف نقشه را نپوشاند.

یک **پنل مدیریت** ساده هم روی مسیر مخفی `/admin-trsguiv` هست: دیدن و تغییر نام و حذف گروه‌ها،
دیدن و حذف اعضا، و تغییر رمز ورود به خود پنل.

پروژه روی **PWA** هم تنظیم شده: با Service Worker، کاشی‌های نقشه تا جایی که کاربر دیده در حافظه
می‌مانند و مسیرِ ثبت‌شدهٔ آخر حتی بدون اینترنت روی نقشه بازمی‌گردد.

**عمداً این‌ها را ندارد:** جست‌وجوی آدرس (geocoder)، گفت‌وگو یا اعلان، تاریخچهٔ جابه‌جایی اعضا،
و هیچ سرویس پولی. داده‌ها روی SQLite می‌نشینند و رابط **بدون گام build و
بدون بسته‌بند جاوااسکریپت** است: نمای Blade، جاوااسکریپت معمولی و یک نسخهٔ بومی‌شده از Leaflet.

برای اجرا، وضعیت متغیرهای محیطی و محدودیت‌های شناخته‌شده به بخش‌های **Running it** و
**Known limitations** در همین پرونده نگاه کنید.

## How it works

1. `/` — guests get a landing page with **ورود** (log in) and an APK download link; signed-in
   users are redirected to their map. The admin panel lives on the secret path `/admin-trsguiv`.
2. `POST /register` takes a name, phone number and password, stores an SMS code and shows it on the
   verification screen. `POST /register/verify` marks the phone verified and returns to login.
3. `POST /login` authenticates a verified phone/password pair with Laravel `Auth` (remember-me on)
   and redirects to `/map`.
4. `POST /groups/create` (authenticated) creates the `groups` row with `owner_user_id` plus an
   accepted `group_members` row for the creator, then opens the members page.
   `GET /map` resolves the user's active accepted membership and renders the map; member state is
   kept in `member_id`, `group_id` and `member_token` session keys.
5. The header bar shows the group name, the member's own name, the live count of active members
   and an **خروج** button (`POST /exit`, which deletes that member row).
6. Every member with a position is rendered as an `L.circleMarker` in a fixed per-member colour
   (assigned once at join time, e.g. `#%06x`).
7. `navigator.geolocation.watchPosition` feeds the browser's current coordinates; every 5 seconds
   the page `fetch`es `POST /group/{group}/sync` with `{lat, lng}`. That one request both uploads
   my position and downloads everyone else's, so it is the sync *and* the heartbeat.
8. The reply replaces the markers: new members get a marker, moved members get `setLatLng`, and
   members missing from the reply have their marker removed. The first reply fits the bounds —
   unless **موقعیت من** is on, in which case it centres on me instead.
9. **موقعیت من** (`#follow`, bottom-left, under the status chip) is a follow-me lock. Tapping it
   fills the pill and `panTo`s the map onto my coordinates; every later geolocation fix pans again,
   so I stay centred while walking. A real drag fires Leaflet's `dragstart` and empties the pill —
   `panTo` itself never fires that event, so the lock cannot switch itself off. Pinch-zoom keeps it,
   since zooming is not panning away. Unlike the route panel's open/closed state, this is live view
   state and is deliberately not remembered between visits.
10. A member is "active" while `last_seen_at` is within the last 20 seconds, so a closed tab
    disappears from the map after two missed ticks.

### `POST /group/{group}/sync`

Requires the member session and a CSRF token (`X-CSRF-TOKEN`); coordinates are validated with
`between:-90,90` and `between:-180,180`. Response:

```json
{
  "members": [{"id": 3, "name": "سارا", "color": "#7a1f8c", "lat": 35.70, "lng": 51.41}],
  "active_count": 3,
  "self": {"id": 3, "name": "سارا"},
  "route": {"rev": "f02c3c14df1f", "distance": 9884.9, "duration": 958.6, "by": "سارا", "at": "2026-10-29T06:35:40+00:00", "direct": false}
}
```

`members` holds only the active members that have reported a position yet; `active_count` counts
every member seen in the last 20 seconds. `route` is `null` while the group has no route, and is
otherwise a small descriptor — the geometry itself never rides on the heartbeat (see below).

## Group route

Any member can set a route for the group: origin, destination and up to seven intermediate
waypoints, all picked by clicking the map (or with **از موقعیت من**, which reuses the browser fix
the page already has). There is no address search, so no geocoder is involved.

The controls sit in the **مسیر گروه** panel and its whole header is one toggle button: tapping it
collapses the panel to that header bar, tapping the bar again opens it — that is what makes the page
usable on a phone, because open, the panel covers a good part of the map. Collapsed, the header
carries a one-line summary instead (**۲٫۴ کیلومتر · ۴ دقیقه**, or **در حال آماده‌سازی…** /
**مسیریابی انجام نشد** while routing has not produced a polyline). The open/closed choice is
per browser, not per group members.

1. `POST /group/{group}/route` stores the picked points on the `groups` row and asks the routing
   service for the road geometry (`App\Support\OsrmRouteService`). Coordinates are rounded to five
   decimals (~1 m) before anything is hashed or sent, so `35.7` and `35.700000` are one route.
   The geometry is asked with `overview=full` (the drawn line follows the streets, vertex by vertex)
   and with `alternatives=`**`OSRM_ALTERNATIVES`**, and the route that gets saved is the fastest
   candidate — shortest distance when two tie on time.
2. Re-submitting the same points changes nothing when the stored row really has a polyline: no new
   revision, no call to the routing service. A row left without geometry (from an earlier outage) is
   recomputed instead, otherwise the group would be stuck on that state forever.
3. Every other member learns about it from the `route` descriptor in their next `sync` reply
   (~120 bytes), and only then fetches the polyline once, conditionally:
   `GET /group/{group}/route/geometry?rev=…` answers **304 empty** when the client already holds
   that revision *and* the row has geometry. A geometry-less row is never answered with 304 — the
   endpoint computes it on the spot (same `rev`, since the points did not change) and sends it.
4. `DELETE /group/{group}/route` clears it again.
5. When routing fails the submit answers **503** with a Persian message and nothing is written to the
   group row. A line with no road geometry is not a route, so the map no longer draws a straight
   dashed "مسیر تخمینی" for it: the client keeps the picked points and retries the polyline on its own
   (3s, 8s, 15s, 30s, 60s) while the panel reads **در حال آماده‌سازی مسیر…**, then
   **مسیریابی انجام نشد…** once that ladder is spent. Server-side, each request gets
   `OSRM_RETRIES` attempts with a `OSRM_RETRY_BACKOFF_MS` backoff, but only for transient faults
   (connection error, 5xx, 429, `Internal_Server_Error`) — a definitive `NoRoute`/`InvalidInput` is
   never retried. Every failure is logged as `OSRM routing failed` with the reason. A 30-second
   cooldown key stops hammering a dead service, and successful geometries are cached for 7 days
   (`CACHE_DRIVER=file`).

Two things sit on top of the polyline, and neither adds a request to the heartbeat:

- **Members on the route** (**اعضا روی مسیر**). Each position is projected onto the drawn polyline
  client-side — the route is turned once into a cumulative-distance index in metres
  (equirectangular approximation about the first vertex, accurate enough at city scale) and every
  member is dropped onto the nearest point of that index. The legend then shows
  **۲٫۴ از ۴ کیلومتر**, or **خارج از مسیر** when the member is more than 200 m off the line; the map
  draws a snapped dot per member with a dashed connector when they are more than 30 m away. The
  toggle is a view preference, remembered in `localStorage`, and the maths needs only the cached
  route, so it keeps working offline.
- **Street names** (**خیابان‌های مسیر**). `GET /group/{group}/route/streets` re-reads the same route
  with `steps=true`, merges consecutive steps that share a name and drops the unnamed ones, and
  returns `{rev, summary, streets:[{name, distance},…]}`. The full OSRM step payload stays on the
  server (a 5 km Tehran route is ~17.7 KB raw, the reduced list ~1 KB), it is fetched once per
  revision, and it is kept in `localStorage` (`gmap.streets.<group>`) — reopening the list asks for
  nothing. `summary` is empty when the route has waypoints: OSRM only fills it for a two-point route.

## HTTP surface

| Method | URI | Name | Purpose |
| --- | --- | --- | --- |
| GET | `/` | `home` | Landing page |
| GET/POST | `/groups/create` | `groups.create.form` / `groups.create` | Create a group and join as its first member |
| GET/POST | `/login` | `login.form` / `login` | Join an existing group |
| GET | `/group/{group}` | `map` | Map page |
| POST | `/group/{group}/sync` | `group.sync` | Upload own position, download all active positions + route descriptor |
| POST | `/group/{group}/route` | `group.route.store` | Set origin/waypoints/destination, compute geometry; **503** and no write when routing fails |
| GET | `/group/{group}/route/geometry` | `group.route.geometry` | Route polyline; `?rev=` answers 304 only when unchanged *and* geometry exists |
| GET | `/group/{group}/route/streets` | `group.route.streets` | Street names along the route, merged and shortened |
| DELETE | `/group/{group}/route` | `group.route.clear` | Remove the group route |
| POST | `/exit` | `exit` | Leave the group (member row deleted) |
| GET/POST | `/admin/login` | `admin.login` / `admin.login.post` | Admin sign-in |
| POST | `/admin/logout` | `admin.logout` | Admin sign-out |
| GET | `/admin` | `admin.groups` | Group list: edit, delete, sortable by name / member count |
| PUT/DELETE | `/admin/groups/{group}` | `admin.groups.update` / `admin.groups.destroy` | Rename a group; delete it with its members |
| GET | `/admin/members` | `admin.members` | All members, filterable by `?group=`, sortable by name / group / last seen |
| PUT/DELETE | `/admin/members/{member}` | `admin.members.update` / `admin.members.destroy` | Rename or remove one member |
| GET/PUT | `/admin/password` | `admin.password` / `admin.password.update` | Change the admin password |

## Data model

`groups` — `id`, `name`, `code`, timestamps, plus the route columns `route_rev` (opaque revision
token), `route_points` (JSON `[[lat,lng],…]` as picked, origin → waypoints → destination),
`route_geom` (JSON geometry from the routing service, `null` when it could not be fetched),
`route_distance` (m) / `route_duration` (s), and `route_set_by` / `route_set_name` / `route_set_at`
for the **مسیر توسط: …** line. `route_set_by` is deliberately *not* a foreign key: `exit` deletes
member rows, and the name is kept as a snapshot so the credit survives the member leaving.

A `(name, code)` pair identifies a group; the code is the only proof of membership, there are no
per-user accounts — which is also why every member may set the route.

`group_members` — `id`, `group_id` (FK, `cascadeOnDelete`), `name`, `token` (64-char unique, kept
in the session to prove the browser owns this row), `color`, `lat`, `lng`, `last_seen_at`, timestamps.

Sessions and cache use the default file driver. `config/admin.php` holds the admin password
settings (see below). The `users` table and `App\Models\User` are Laravel scaffolding left in place
but unused by this app.

## Code map

- `routes/web.php` — every route above.
- `app/Http/Controllers/GroupController.php` — landing, create, login, exit; the private `join()`
  that creates a member with a random token and colour.
- `app/Http/Controllers/MapController.php` — renders the map, and the `sync()` heartbeat.
- `app/Http/Controllers/RouteController.php` — `store()` / `geometry()` / `streets()` / `clear()` for
  the group route.
- `app/Support/OsrmRouteService.php` — the only outbound HTTP calls in the app: canonical rounding,
  cache, timeout, failure cooldown, the `[lng,lat] → [lat,lng]` swap, and the step→street reduction.
  Two cache keys per route: `osrm:route:*` holds the geometry, `osrm:streets:*` the step names.
- `app/Http/Controllers/Admin/{Auth,Group,Member,Password}Controller.php` — the panel.
- `app/Http/Controllers/Controller.php` — `relativeRedirect()` (see the proxy section).
- `app/Http/Middleware/AdminAuthenticate.php` — `admin` route middleware; session key
  `admin_authenticated`.
- `app/Support/AdminAuth.php` — reads/verifies/writes the admin password.
- `resources/views/` — `home`, `create`, `login`, `map`, and `admin/{layout,login,groups,members,password}`
  plus `admin/partials/{sort-link,pager}`.
- `public/vendor/leaflet/` — Leaflet 1.9.4 vendored instead of a CDN `<script>` without SRI.
- `public/sw.js` — the service worker (PWA shell, offline page, and cached map tiles). It is
  registered by `resources/views/partials/pwa-sw.blade.php` on every page.

## Offline behaviour

The app is a PWA: `public/manifest.json`, `public/offline.html` and `public/sw.js`. The worker is
cache-first for the shell, network-first for pages (falling back to `offline.html`), and it never
caches `POST`s — which is why the sync heartbeat always reaches the network.

When a member loses connection:

- **Tiles are cached.** `OSM` tile responses are stored in their own cache with a 900-tile bound
  (a rough LRU, since `CacheStorage` keeps no access times), so the area a member already looked at
  still paints offline. Leaflet asks for tiles without `crossOrigin`, so those responses are
  *opaque*: `res.ok` is false and `res.type === 'opaque'` is what makes them cacheable.
- **The route and the last known positions are kept** in `localStorage`
  (`gmap.route.<group>`, `gmap.pos.<group>`), restored before the first sync so the map is not blank.
  The route is *not* cached by the worker — the `?rev=` conditional request is the cache. The street
  list (`gmap.streets.<group>`) and the **اعضا روی مسیر** switch (`gmap.onroute.<group>`) survive too,
  so projecting members onto the route stays available with no connection. So does the open/closed
  state of the **مسیر گروه** panel (`gmap.routepanel.<group>`), which is a view preference and nothing
  anybody else on the group sees.
- **Own position is queued, newest only** (`gmap.outbox.<group>`). The server stores only the latest
  position per member, so replaying a queue of old fixes would be wasted work; on the `online` event
  or the next tick the newest fix is sent once and the member reappears.
- Stale data is shown as stale: the status line says the data may be old and the cached member
  markers are dimmed.

Remember that "active" is a 20-second window: a member whose device is offline disappears from
everyone else's map even though their own screen still shows the group.

## Deliberate conventions

**All URLs are relative.** `route()` is always called with the third argument `false`
(`route('map', $group, false)`), and redirects go through `Controller::relativeRedirect()`.
`redirect()->to()` re-absolutises the path through `UrlGenerator::to()`, which would put the
internal Laravel host and port (e.g. `map.mysite.com:8043/login`) into the `Location` header
behind nginx. `relativeRedirect()` fixes the target back to the bare path after building the
response, so the browser never learns the origin port. This is why a plain
`redirect()->route()`/`back()` does not appear in this codebase.

**Escaping.** Member and group names only ever reach the DOM through Blade's `{{ }}` or
`textContent`. Leaflet's tooltip/`bindTooltip` API injects HTML, so names are rendered in the
legend with `createElement` + `textContent` rather than as a markup string.

**Admin safety.** Deleting a group requires retyping its name (`confirm_name`). Deleting a member
is a single confirmed row action. Login attempts are rate limited to 5 per minute per IP.

**Sorting** uses `orderByRaw('LOWER(...) asc|desc')` so `asd` and `Beta` interleave case
insensitively, and the direction argument is normalised to `asc|desc` before it reaches SQL.

## Running it

```bash
composer install
cp .env.example .env          # .env already ships configured for SQLite
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve --port=8000
```

Relevant `.env` keys: `DB_CONNECTION=sqlite`, `DB_FOREIGN_KEYS=1`, `SESSION_DOMAIN=` (empty),
`TRUSTED_PROXIES=127.0.0.1`, `OSRM_BASE_URL=` (the routing service; point it at your own OSRM for
production traffic), `OSRM_TIMEOUT`, `OSRM_CONNECT_TIMEOUT`, `OSRM_RETRIES`,
`OSRM_RETRY_BACKOFF_MS` and `OSRM_ALTERNATIVES` (how many candidate routes to ask for and compare).
MySQL still works if you prefer it — set the usual `DB_*` keys and re-run the migrations.

`php artisan test` runs on an in-memory SQLite database (`phpunit.xml`); without those two keys the
suite would migrate over — and empty — your real `database/database.sqlite`. `phpunit.xml` also
points `OSRM_BASE_URL` at an unresponsive local port and silences the log channel, so a test that
forgets `Http::fake()` fails fast instead of calling the routing service or filling your dev log.

## Group map behind nginx

All form actions, redirects and the location-sync endpoint are emitted as relative
paths, so the app works on any domain or port without changing `APP_URL`.

Have nginx forward the original scheme/host and let Laravel trust them
(`TRUSTED_PROXIES` in `.env` must list the proxy address, e.g. `127.0.0.1`):

```nginx
location / {
    proxy_pass http://127.0.0.1:8000;
    proxy_set_header Host              $host;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header X-Forwarded-Host  $host;
    proxy_set_header X-Forwarded-Port  $server_port;
    proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
}
```

Keep `SESSION_DOMAIN` empty so the session cookie is issued for whichever host the
browser used. Browsers only allow geolocation on HTTPS or `localhost`.

After deploying these changes run `php artisan optimize:clear` and restart the Laravel
process (`php artisan serve`, `php-fpm`, or the supervisor service) so no stale compiled
views or opcode are served.

## Admin panel

`/admin-trsguiv` is protected by a single password stored in `config/admin.php`:

- fresh install / forgotten password → the panel opens with `default_password`
  (currently `123456`);
- saving a new password in **رمز عبور** writes its bcrypt hash into the
  `password_hash` line of that same file;
- to recover, write a password into the text file `storage/app/admin-recovery.txt`; it is
  accepted immediately, so log in, save a new password from the UI and delete that file;
- alternatively, edit the `'password_hash'` line back to `''` — the panel again accepts
  `default_password`. The config file is read directly at runtime, so this also works when
  the config is cached.

Change `default_password` to your own recovery secret after the first login. Admin logins
are rate limited to 5 attempts per minute per IP.

Writing the hash rewrites `config/admin.php` atomically (temp file + `rename`, mode `0644`) from a
template that keeps the Persian comments and the current `default_password`, so `php artisan
config:cache` never shadows the recovery path.

## Known limitations

- The map tiles come from OpenStreetMap, so the page needs outbound internet access. Cached tiles
  only cover the area a member has already looked at.
- Route geometry comes from the public OSRM demo, which is free and keyless but rate-limited and not
  meant for production traffic — self-host OSRM and set `OSRM_BASE_URL` when usage grows. The app
  survives a blip (one retry, then a bounded retry ladder on the client), but while routing is
  unavailable the map shows only the origin and destination dots and no line at all: a straight
  dashed "estimated route" is not a route. Routes across a border may simply return `NoRoute`, which
  is a definitive answer and is reported as such rather than retried.
- Positions are polled, not pushed: up to 5 seconds of lag, one request per member per tick. A
  WebSocket/WebTransport build would be the next step if member counts grow.
- Street names are whatever OpenStreetMap has: unnamed ramps and footpaths come back blank and are
  left out of the list, so a route through unnamed ways can show only a few entries.
- Browsers throttle timers in background tabs, so a member who switches apps may report late and
  briefly drop out of the active list.
- The group code is the only membership credential; anyone who knows it can join, and there is no
  way to kick a member permanently (only delete their row).
- SQLite is fine for this scale but serialises writes; move to MySQL/MariaDB if you see lock waits.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
