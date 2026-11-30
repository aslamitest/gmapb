<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ایجاد گروه</title>
    <style>
        body { margin:0; font-family:system-ui, sans-serif; background:#0f172a; color:#e2e8f0; display:flex; min-height:100vh; }
        .card { margin:auto; width:min(420px, 92vw); background:#1e293b; border:1px solid #334155; border-radius:16px; padding:1.5rem; }
        h1 { font-size:1.4rem; margin-top:0; }
        label { display:block; margin:.9rem 0 .3rem; font-size:.9rem; color:#94a3b8; }
        input { width:100%; box-sizing:border-box; padding:.7rem .8rem; border-radius:10px; border:1px solid #334155;
                background:#0f172a; color:#e2e8f0; font-size:1rem; }
        button { width:100%; margin-top:1.3rem; padding:.8rem; border:0; border-radius:10px; background:#2563eb;
                 color:#fff; font-size:1.05rem; cursor:pointer; }
        .err { color:#f87171; font-size:.85rem; margin-top:.4rem; }
        .hint { font-size:.8rem; color:#64748b; }
        a.back { display:inline-block; margin-top:1rem; color:#94a3b8; font-size:.9rem; }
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

    <label for="group_code">کد تایید گروه</label>
    <input id="group_code" name="group_code" value="{{ old('group_code', $suggestedCode) }}" maxlength="50" required>
    <div class="hint">این کد را به دوستانتان بدهید تا بتوانند وارد گروه شوند.</div>
    @error('group_code')<div class="err">{{ $message }}</div>@enderror

    <label for="member_name">نام شما</label>
    <input id="member_name" name="member_name" value="{{ old('member_name') }}" required>
    @error('member_name')<div class="err">{{ $message }}</div>@enderror

    <button type="submit">ساختن گروه و ورود</button>
    <a class="back" href="{{ route('home', [], false) }}">بازگشت</a>
</form>
    @include("partials.pwa-sw")
</body>
</html>
