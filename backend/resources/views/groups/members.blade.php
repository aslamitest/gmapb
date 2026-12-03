<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>اعضای گروه</title>
    <style>
        body{margin:0;font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;min-height:100vh}
        .wrap{max-width:760px;margin:0 auto;padding:1rem}.card{background:#1e293b;border:1px solid #334155;border-radius:14px;padding:1rem;margin-bottom:1rem}
        h1{margin:.2rem 0 1rem;font-size:1.4rem} h2{font-size:1rem;margin:0 0 .7rem;color:#cbd5e1}
        input,button{font:inherit} input{width:100%;box-sizing:border-box;padding:.65rem .8rem;border-radius:10px;border:1px solid #334155;background:#0f172a;color:#e2e8f0}
        .row{display:flex;gap:.5rem;flex-wrap:wrap}.row>*{flex:1} button,.btn{padding:.65rem .9rem;border-radius:10px;border:0;background:#2563eb;color:#fff;cursor:pointer;text-decoration:none;display:inline-block}
        .btn.secondary{background:#334155}.btn.danger{background:#7f1d1d}.muted{color:#94a3b8;font-size:.85rem}.ok{color:#86efac;font-size:.85rem;margin:.4rem 0}.err{color:#f87171;font-size:.85rem;margin:.4rem 0}
        table{width:100%;border-collapse:collapse} th,td{padding:.55rem;border-bottom:1px solid #334155;text-align:right;font-size:.9rem}
        .pill{display:inline-block;padding:.15rem .5rem;border-radius:999px;font-size:.75rem;background:#334155}.pill.pending{background:#854d0e}
        form.inline{display:inline}
    </style>
    @include("partials.pwa-head")
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>گروه: {{ $group->name }}</h1>
        <div class="muted">کد گروه: {{ $group->code }}</div>
        @if(session('status'))<div class="ok">{{ session('status') }}</div>@endif
        @error('phone')<div class="err">{{ $message }}</div>@enderror
        @error('group_name')<div class="err">{{ $message }}</div>@enderror
        @error('group')<div class="err">{{ $message }}</div>@enderror
    </div>

    @if($isOwner)
    <div class="card">
        <h2>ویرایش نام گروه</h2>
        <form method="POST" action="{{ route('groups.update', $group, false) }}" class="row">
            @csrf @method('PUT')
            <input name="group_name" value="{{ old('group_name', $group->name) }}" required>
            <button type="submit">ذخیره</button>
        </form>
    </div>
    <div class="card">
        <h2>دعوت عضو جدید</h2>
        <form method="POST" action="{{ route('groups.members.invite', $group, false) }}" class="row">
            @csrf
            <input name="phone" value="{{ old('phone') }}" placeholder="شماره تلفن عضو" inputmode="tel" required>
            <button type="submit">ارسال دعوت</button>
        </form>
    </div>
    @endif

    <div class="card">
        <h2>اعضا</h2>
        <table>
            <thead><tr><th>نام</th><th>شماره</th><th>وضعیت</th>@if($isOwner)<th></th>@endif</tr></thead>
            <tbody>
            @foreach($members as $m)
                <tr>
                    <td>{{ $m->name }} @if($m->user_id === $group->owner_user_id)<span class="pill">سازنده</span>@endif</td>
                    <td>{{ optional($m->user)->phone ?? $m->invited_phone ?? '—' }}</td>
                    <td>
                        @if($m->status === 'pending')<span class="pill pending">در انتظار</span>
                        @else<span class="pill">فعال</span>@endif
                    </td>
                    @if($isOwner)
                    <td>
                        @if($m->user_id !== $group->owner_user_id)
                        <form method="POST" action="{{ route('groups.members.remove', [$group, $m], false) }}" class="inline" onsubmit="return confirm('عضو حذف شود؟')">
                            @csrf @method('DELETE')
                            <button class="btn danger" type="submit">حذف</button>
                        </form>
                        @endif
                    </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    @if($isOwner)
    <div class="card">
        <h2>حذف گروه</h2>
        <p class="muted">با حذف گروه، همه اعضا و صداهای ارسالی نیز حذف می‌شوند.</p>
        <form method="POST" action="{{ route('groups.destroy', $group, false) }}" onsubmit="return confirm('گروه و همه اعضا و صداها حذف شوند؟')">
            @csrf @method('DELETE')
            <button class="btn danger" type="submit">حذف گروه</button>
        </form>
    </div>
    @else
    <div class="card">
        <h2>خروج از گروه</h2>
        <p class="muted">برای ساخت گروه جدید ابتدا باید از این گروه خارج شوید.</p>
        <form method="POST" action="{{ route('groups.leave', $group, false) }}" onsubmit="return confirm('از گروه خارج شوید؟')">
            @csrf
            <button class="btn danger" type="submit">خروج از گروه</button>
        </form>
    </div>
    @endif

    <a class="btn secondary" href="{{ route('map.page', [], false) }}">بازگشت به نقشه</a>
</div>
@include("partials.pwa-sw")
</body></html>
