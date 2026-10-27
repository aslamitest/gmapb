# Group Map — نقشه‌ی گروهی

A small realtime-ish "where is everyone" web app. Members join a named group with a shared
confirmation code, and every member's phone/PC position is posted to the server every 5
seconds; the server answers with the positions of all currently active members, which are
drawn as coloured circles on an OpenStreetMap view. The interface is Persian and RTL.

No framework-side build step and no JavaScript bundler: Blade views, vanilla ES2017, and a
locally vendored copy of Leaflet.

Stack: Laravel 8.83 on PHP 8.3, SQLite, Blade, Leaflet 1.9.4 (`public/vendor/leaflet/`),
OpenStreetM tile layer.

## How it works

1. `/` — the landing page offers two choices: **ساخت گروه** (create a group) and **ورود** (log in).
   A third link opens the admin panel.
2. `POST /groups/create` takes a group name, a group confirmation code and the creator's own
   name, then creates the `groups` row plus a `group_members` row and drops straight into the map.
3. `POST /login` takes the member's name, the group name and the group code. A wrong code or an
   unknown group is rejected with an error on the form; a match creates a new member row.
4. Both flows end on `GET /group/{group}` — the map page, and store only three session keys:
   `member_id`, `group_id`, `member_token`.
5. The header bar shows the group name, the member's own name, the live count of active members
   and an **خروج** button (`POST /exit`, which deletes that member row).
6. Every member with a position is rendered as an `L.circleMarker` in a fixed per-member colour
   (assigned once at join time, e.g. `#%06x`).
7. `navigator.geolocation.watchPosition` feeds the browser's current coordinates; every 5 seconds
   the page `fetch`es `POST /group/{group}/sync` with `{lat, lng}`. That one request both uploads
   my position and downloads everyone else's, so it is the sync *and* the heartbeat.
8. The reply replaces the markers: new members get a marker, moved members get `setLatLng`, and
   members missing from the reply have their marker removed. The first reply fits the bounds.
9. A member is "active" while `last_seen_at` is within the last 20 seconds, so a closed tab
   disappears from the map after two missed ticks.

### `POST /group/{group}/sync`

Requires the member session and a CSRF token (`X-CSRF-TOKEN`); coordinates are validated with
`between:-90,90` and `between:-180,180`. Response:

```json
{
  "members": [{"id": 3, "name": "سارا", "color": "#7a1f8c", "lat": 35.70, "lng": 51.41}],
  "active_count": 3,
  "self": {"id": 3, "name": "سارا"}
}
```

`members` holds only the active members that have reported a position yet; `active_count` counts
every member seen in the last 20 seconds.

## HTTP surface

| Method | URI | Name | Purpose |
| --- | --- | --- | --- |
| GET | `/` | `home` | Landing page |
| GET/POST | `/groups/create` | `groups.create.form` / `groups.create` | Create a group and join as its first member |
| GET/POST | `/login` | `login.form` / `login` | Join an existing group |
| GET | `/group/{group}` | `map` | Map page |
| POST | `/group/{group}/sync` | `group.sync` | Upload own position, download all active positions |
| POST | `/exit` | `exit` | Leave the group (member row deleted) |
| GET/POST | `/admin/login` | `admin.login` / `admin.login.post` | Admin sign-in |
| POST | `/admin/logout` | `admin.logout` | Admin sign-out |
| GET | `/admin` | `admin.groups` | Group list: edit, delete, sortable by name / member count |
| PUT/DELETE | `/admin/groups/{group}` | `admin.groups.update` / `admin.groups.destroy` | Rename a group; delete it with its members |
| GET | `/admin/members` | `admin.members` | All members, filterable by `?group=`, sortable by name / group / last seen |
| PUT/DELETE | `/admin/members/{member}` | `admin.members.update` / `admin.members.destroy` | Rename or remove one member |
| GET/PUT | `/admin/password` | `admin.password` / `admin.password.update` | Change the admin password |

## Data model

`groups` — `id`, `name`, `code`, timestamps. A `(name, code)` pair identifies a group; the code is
the only proof of membership, there are no per-user accounts.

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
- `app/Http/Controllers/Admin/{Auth,Group,Member,Password}Controller.php` — the panel.
- `app/Http/Controllers/Controller.php` — `relativeRedirect()` (see the proxy section).
- `app/Http/Middleware/AdminAuthenticate.php` — `admin` route middleware; session key
  `admin_authenticated`.
- `app/Support/AdminAuth.php` — reads/verifies/writes the admin password.
- `resources/views/` — `home`, `create`, `login`, `map`, and `admin/{layout,login,groups,members,password}`
  plus `admin/partials/{sort-link,pager}`.
- `public/vendor/leaflet/` — Leaflet 1.9.4 vendored instead of a CDN `<script>` without SRI.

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
`TRUSTED_PROXIES=127.0.0.1`. MySQL still works if you prefer it — set the usual `DB_*` keys and
re-run the migrations.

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

`/admin` is protected by a single password stored in `config/admin.php`:

- fresh install / forgotten password → the panel opens with `default_password`
  (currently `123456`);
- saving a new password in **رمز عبور** writes its bcrypt hash into the
  `password_hash` line of that same file;
- to recover, edit that one line back to `'password_hash' => '',` — the panel again
  accepts `default_password`, and you can store a new password from the UI. The file is
  read directly at runtime, so this also works when the config is cached.

Change `default_password` to your own recovery secret after the first login. Admin logins
are rate limited to 5 attempts per minute per IP.

Writing the hash rewrites `config/admin.php` atomically (temp file + `rename`, mode `0644`) from a
template that keeps the Persian comments and the current `default_password`, so `php artisan
config:cache` never shadows the recovery path.

## Known limitations

- Positions are polled, not pushed: up to 5 seconds of lag, one request per member per tick. A
  WebSocket/WebTransport build would be the next step if member counts grow.
- Browsers throttle timers in background tabs, so a member who switches apps may report late and
  briefly drop out of the active list.
- The group code is the only membership credential; anyone who knows it can join, and there is no
  way to kick a member permanently (only delete their row).
- The map tiles come from OpenStreetMap, so the page needs outbound internet access.
- SQLite is fine for this scale but serialises writes; move to MySQL/MariaDB if you see lock waits.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
