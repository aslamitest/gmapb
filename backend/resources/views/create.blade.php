<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ایجاد گروه</title>
    <style>
        body{margin:0;font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;min-height:100vh}
        .card{margin:auto;width:min(420px,92vw);background:#1e293b;border:1px solid #334155;border-radius:16px;padding:1.5rem}
        h1{margin:0 0 .5rem;font-size:1.4rem} label{display:block;margin:.9rem 0 .3rem;font-size:.9rem;color:#94a3b8}
        input{width:100%;box-sizing:border-box;padding:.7rem .8rem;border-radius:10px;border:1px solid #334155;background:#0f172a;color:#e2e8f0;font-size:1rem}
        button,.btn{width:100%;margin-top:1rem;padding:.8rem;border:0;border-radius:10px;background:#2563eb;color:#fff;font-size:1rem;cursor:pointer;display:block;text-align:center;text-decoration:none;box-sizing:border-box}
        .btn{background:#334155}.err{color:#f87171;font-size:.85rem;margin-top:.4rem}.muted{color:#94a3b8;font-size:.85rem;margin-top:.5rem}
    </style>
    @include("partials.pwa-head")
</head>
<body>
<form class="card" method="POST" action="{{ route('groups.create', [], false) }}">
    @csrf
    <h1>ایجاد گروه جدید</h1>
    <label for="group_name">نام گروه</label>
    <input id="group_name" name="group_name" value="{{ old('group_name') }}" required>
    @error('group_name')<div class="err">{{ $message }}</div>@enderror
    <div class="muted">کد یکتا گروه پس از ایجاد ساخته میشود.</div>
    <button type="submit">ایجاد گروه</button>
    <a class="btn" href="{{ route('map.page', [], false) }}">بازگشت به نقشه</a>
</form>
@include("partials.pwa-sw")
</body></html>
