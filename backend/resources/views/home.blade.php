<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نقشه گروهی</title>
    <style>
        body { margin:0; font-family: system-ui, sans-serif; background:#0f172a; color:#e2e8f0; display:flex; min-height:100vh; }
        .wrap { margin:auto; text-align:center; padding:2rem; width:min(420px, 92vw); }
        h1 { font-size:1.8rem; margin-bottom:.4rem; }
        p.lead { color:#94a3b8; margin-top:0; }
        .btn { display:block; margin:.8rem 0; padding:.9rem 1rem; border-radius:12px; text-decoration:none;
               background:#1e293b; color:#e2e8f0; border:1px solid #334155; font-size:1.05rem; }
        .btn.primary { background:#2563eb; border-color:#2563eb; }
    </style>
    @include("partials.pwa-head")
</head>
<body>
<div class="wrap">
    <h1>نقشه گروهی</h1>
    <p class="lead">یک گروه بسازید یا در گروهی که دوستانتان ساخته‌اند وارد شوید.</p>
    <a class="btn primary" href="{{ route('groups.create.form', [], false) }}">ایجاد گروه جدید</a>
    <a class="btn" href="{{ route('login.form', [], false) }}">ورود به گروه</a>
    <a class="btn" href="{{ route('apk.download', [], false) }}">دانلود اپ اندروید (APK)</a>
    <a class="btn" href="{{ route('admin.groups', [], false) }}">پنل مدیریت</a>
</div>
    @include("partials.pwa-sw")
</body>
</html>
