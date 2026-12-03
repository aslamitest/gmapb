<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ورود</title>
    <style>
        body{margin:0;font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;min-height:100vh}
        .card{margin:auto;width:min(420px,92vw);background:#1e293b;border:1px solid #334155;border-radius:16px;padding:1.5rem}
        h1{margin:0 0 .5rem;font-size:1.4rem} label{display:block;margin:.9rem 0 .3rem;font-size:.9rem;color:#94a3b8}
        input{width:100%;box-sizing:border-box;padding:.7rem .8rem;border-radius:10px;border:1px solid #334155;background:#0f172a;color:#e2e8f0;font-size:1rem}
        button,.btn{width:100%;margin-top:1rem;padding:.8rem;border:0;border-radius:10px;background:#2563eb;color:#fff;font-size:1rem;cursor:pointer;display:block;text-align:center;text-decoration:none;box-sizing:border-box}
        .btn{background:#334155}.err{color:#f87171;font-size:.85rem;margin-top:.4rem}.ok{color:#86efac;font-size:.85rem;margin-top:.4rem}
    </style>
    @include("partials.pwa-head")
</head>
<body>
<form class="card" method="POST" action="{{ route('login', [], false) }}">
    @csrf
    <h1>ورود</h1>
    @if(session('status'))<div class="ok">{{ session('status') }}</div>@endif
    <label for="phone">شماره تلفن</label>
    <input id="phone" name="phone" value="{{ old('phone', $phone) }}" inputmode="tel" autocomplete="tel" required>
    @error('phone')<div class="err">{{ $message }}</div>@enderror
    <label for="password">رمز عبور</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    @error('password')<div class="err">{{ $message }}</div>@enderror
    <button type="submit">ورود</button>
    <a class="btn" href="{{ route('register.form', [], false) }}">ثبت نام</a>
    <a class="btn" href="{{ route('home', [], false) }}">بازگشت</a>
</form>
@include("partials.pwa-sw")
</body></html>
