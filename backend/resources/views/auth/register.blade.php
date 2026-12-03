<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ثبت نام</title>
    <style>
        body{margin:0;font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;min-height:100vh}
        .card{margin:auto;width:min(420px,92vw);background:#1e293b;border:1px solid #334155;border-radius:16px;padding:1.5rem}
        h1{margin:0 0 .5rem;font-size:1.4rem} label{display:block;margin:.9rem 0 .3rem;font-size:.9rem;color:#94a3b8}
        input{width:100%;box-sizing:border-box;padding:.7rem .8rem;border-radius:10px;border:1px solid #334155;background:#0f172a;color:#e2e8f0;font-size:1rem}
        button,.btn{width:100%;margin-top:1rem;padding:.8rem;border:0;border-radius:10px;background:#2563eb;color:#fff;font-size:1rem;cursor:pointer;display:block;text-align:center;text-decoration:none;box-sizing:border-box}
        .btn{background:#334155}.err{color:#f87171;font-size:.85rem;margin-top:.4rem}
    </style>
    @include("partials.pwa-head")
</head>
<body>
<form class="card" method="POST" action="{{ route('register', [], false) }}">
    @csrf
    <h1>ثبت نام</h1>
    <label for="name">نام</label>
    <input id="name" name="name" value="{{ old('name') }}" required>
    @error('name')<div class="err">{{ $message }}</div>@enderror
    <label for="phone">شماره تلفن</label>
    <input id="phone" name="phone" value="{{ old('phone') }}" inputmode="tel" autocomplete="tel" required>
    @error('phone')<div class="err">{{ $message }}</div>@enderror
    <label for="password">رمز عبور</label>
    <input id="password" name="password" type="password" autocomplete="new-password" required>
    @error('password')<div class="err">{{ $message }}</div>@enderror
    <label for="password_confirmation">تکرار رمز عبور</label>
    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
    <button type="submit">ثبت</button>
    <a class="btn" href="{{ route('login.form', [], false) }}">بازگشت به ورود</a>
</form>
@include("partials.pwa-sw")
</body></html>
