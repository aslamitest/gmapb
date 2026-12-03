<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تایید پیامک</title>
    <style>
        body{margin:0;font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;min-height:100vh}
        .card{margin:auto;width:min(420px,92vw);background:#1e293b;border:1px solid #334155;border-radius:16px;padding:1.5rem}
        h1{margin:0 0 .5rem;font-size:1.4rem} label{display:block;margin:.9rem 0 .3rem;font-size:.9rem;color:#94a3b8}
        input{width:100%;box-sizing:border-box;padding:.7rem .8rem;border-radius:10px;border:1px solid #334155;background:#0f172a;color:#e2e8f0;font-size:1rem}
        button,.btn{width:100%;margin-top:1rem;padding:.8rem;border:0;border-radius:10px;background:#2563eb;color:#fff;font-size:1rem;cursor:pointer;display:block;text-align:center;text-decoration:none;box-sizing:border-box}
        .btn{background:#334155}.err{color:#f87171;font-size:.85rem;margin-top:.4rem}.hint{color:#fbbf24;font-size:.85rem;margin-top:.6rem}
    </style>
    @include("partials.pwa-head")
</head>
<body>
<form class="card" method="POST" action="{{ route('register.verify', [], false) }}">
    @csrf
    <h1>تایید شماره تلفن</h1>
    <label for="phone">شماره تلفن</label>
    <input id="phone" name="phone" value="{{ old('phone', $phone) }}" readonly>
    <label for="sms_code">کد پیامک</label>
    <input id="sms_code" name="sms_code" inputmode="numeric" autocomplete="one-time-code" required>
    @error('sms_code')<div class="err">{{ $message }}</div>@enderror
    @if($smsCodePreview)<div class="hint">کد (نمایشی موقت): {{ $smsCodePreview }}</div>@endif
    <button type="submit">تایید و ادامه</button>
    <a class="btn" href="{{ route('register.form', [], false) }}">بازگشت</a>
</form>
@include("partials.pwa-sw")
</body></html>
