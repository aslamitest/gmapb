<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نقشه گروهی</title>
    <style>
        body{margin:0;font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;min-height:100vh}
        .wrap{margin:auto;text-align:center;padding:2rem;width:min(420px,92vw)}
        h1{font-size:1.8rem;margin-bottom:.4rem} p{color:#94a3b8}
        .btn{display:block;margin:.8rem 0;padding:.9rem 1rem;border-radius:12px;text-decoration:none;background:#2563eb;color:#fff;border:1px solid #2563eb;font-size:1.05rem}
        .btn.secondary{background:#1e293b;border-color:#334155;color:#e2e8f0}
    </style>
    @include("partials.pwa-head")
</head>
<body>
<div class="wrap">
    <h1>نقشه گروهی</h1>
    <p>موقعیت خود و اعضای گروه را روی نقشه ببینید.</p>
    <a class="btn" href="{{ route('login.form', [], false) }}">ورود</a>
    <a class="btn secondary" href="{{ route('apk.download', [], false) }}">دانلود اپ اندروید (APK)</a>
</div>
@include("partials.pwa-sw")
</body></html>
