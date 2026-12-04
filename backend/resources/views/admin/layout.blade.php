<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>پنل مدیریت — @yield('title', 'مدیریت')</title>
    <style>
        body { margin:0; font-family:system-ui, sans-serif; background:#0f172a; color:#e2e8f0; }
        #nav { display:flex; align-items:center; gap:1rem; padding:.8rem 1rem; background:#1e293b;
               border-bottom:1px solid #334155; flex-wrap:wrap; }
        #nav a { color:#e2e8f0; text-decoration:none; padding:.35rem .7rem; border-radius:8px; font-size:.95rem; }
        #nav a:hover { background:#334155; }
        #nav .grow { flex:1; }
        main { padding:1.2rem; max-width:1080px; margin:0 auto; }
        h1 { font-size:1.3rem; margin:0 0 1rem; }
        table { width:100%; border-collapse:collapse; background:#1e293b; border-radius:12px; overflow:hidden; }
        th, td { padding:.55rem .7rem; border-bottom:1px solid #334155; text-align:right; font-size:.9rem; vertical-align:top; }
        th { background:#0f172a; color:#94a3b8; font-weight:600; white-space:nowrap; }
        th a { color:#cbd5e1; text-decoration:none; }
        td a { color:#93c5fd; text-decoration:none; }
        form.inline { display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; margin:.4rem 0; }
        input[type=text], input[type=password], input[type=number], select { padding:.45rem .6rem; border-radius:8px; border:1px solid #334155;
               background:#0f172a; color:#e2e8f0; font-size:.9rem; }
        button { padding:.45rem .8rem; border:0; border-radius:8px; background:#2563eb; color:#fff; cursor:pointer; font-size:.85rem; }
        button.danger { background:#7f1d1d; }
        .card { background:#1e293b; border:1px solid #334155; border-radius:14px; padding:1.2rem; max-width:440px; margin:3rem auto; }
        .card label { display:block; margin:.7rem 0 .3rem; color:#94a3b8; font-size:.9rem; }
        .card input { width:100%; box-sizing:border-box; }
        .err { color:#f87171; font-size:.85rem; margin-top:.5rem; }
        .ok { color:#4ade80; font-size:.85rem; margin-bottom:1rem; }
        .note { color:#fbbf24; font-size:.85rem; background:#1e293b; border:1px solid #78350f;
                border-radius:10px; padding:.6rem .8rem; margin-bottom:1rem; }
        .muted { color:#64748b; }
        .pager { display:flex; gap:.8rem; align-items:center; margin-top:.9rem; font-size:.85rem; }
        .pager a { color:#93c5fd; text-decoration:none; }
        details summary { cursor:pointer; color:#93c5fd; font-size:.85rem; }
        .dot { display:inline-block; width:12px; height:12px; border-radius:50%; vertical-align:middle; }
    </style>
    @include("partials.pwa-head")
</head>
<body>
<nav id="nav">
    <a href="{{ route('admin.groups', [], false) }}">گروه‌ها</a>
    <a href="{{ route('admin.groups.settings', [], false) }}">تنظیمات گروه‌ها</a>
    <a href="{{ route('admin.users', [], false) }}">کاربران</a>
    <a href="{{ route('admin.users.settings', [], false) }}">تنظیمات کاربران</a>
    <a href="{{ route('admin.settings', [], false) }}">تنظیمات پیشفرض</a>
    <a href="{{ route('admin.members', [], false) }}">همه اعضا</a>
    <a href="{{ route('admin.password', [], false) }}">رمز عبور</a>
    <span class="grow"></span>
    <form method="POST" action="{{ route('admin.logout', [], false) }}" style="margin:0">
        @csrf
        <button type="submit" class="danger">خروج از پنل</button>
    </form>
</nav>
<main>
    @yield('content')
</main>
    @include("partials.pwa-sw")
</body>
</html>
