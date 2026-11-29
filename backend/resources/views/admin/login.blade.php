<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ورود پنل مدیریت</title>
    <style>
        body { margin:0; font-family:system-ui, sans-serif; background:#0f172a; color:#e2e8f0; display:flex; min-height:100vh; }
        .card { margin:auto; width:min(360px, 92vw); background:#1e293b; border:1px solid #334155; border-radius:16px; padding:1.5rem; }
        h1 { font-size:1.3rem; margin-top:0; }
        label { display:block; margin:.9rem 0 .3rem; font-size:.9rem; color:#94a3b8; }
        input { width:100%; box-sizing:border-box; padding:.7rem .8rem; border-radius:10px; border:1px solid #334155;
                background:#0f172a; color:#e2e8f0; font-size:1rem; }
        button { width:100%; margin-top:1.3rem; padding:.8rem; border:0; border-radius:10px; background:#2563eb; color:#fff;
                 font-size:1.05rem; cursor:pointer; }
        .back { display:block; margin-top:1rem; text-align:center; color:#94a3b8; font-size:.9rem; }
        .err { color:#f87171; font-size:.85rem; margin-top:.5rem; }
    </style>
    @include("partials.pwa-head")
</head>
<body>
<form class="card" method="POST" action="{{ route('admin.login.post', [], false) }}">
    @csrf
    <h1>ورود به پنل مدیریت</h1>
    <label for="password">رمز عبور</label>
    <input type="password" id="password" name="password" autocomplete="current-password" required autofocus>
    @error('password')<div class="err">{{ $message }}</div>@enderror
    <button type="submit">ورود</button>
    <a class="back" href="{{ route('home', [], false) }}">بازگشت به صفحه اصلی</a>
</form>
    @include("partials.pwa-sw")
</body>
</html>
