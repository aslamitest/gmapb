@extends('admin.layout')

@section('title', 'تنظیمات کاربران')

@section('content')
    <h1>تنظیمات همه کاربران</h1>

    @if(session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif

    <div class="note">
        تعداد کاربران: {{ number_format($totalUsers) }} —
        فعال در ذخیره موقعیت: {{ number_format($enabledUsers) }}
    </div>

    <form class="card" method="POST" action="{{ route('admin.users.settings.update', [], false) }}" style="margin:0;max-width:520px">
        @csrf
        @method('PUT')

        <label for="location_history_mode">وضعیت ذخیره موقعیت برای همه کاربران</label>
        <select id="location_history_mode" name="location_history_mode" style="width:100%;box-sizing:border-box">
            <option value="keep" @if(old('location_history_mode', 'keep') === 'keep') selected @endif>بدون تغییر</option>
            <option value="enable" @if(old('location_history_mode') === 'enable') selected @endif>فعال برای همه</option>
            <option value="disable" @if(old('location_history_mode') === 'disable') selected @endif>غیرفعال برای همه</option>
        </select>
        @error('location_history_mode')<div class="err">{{ $message }}</div>@enderror

        <label for="location_history_min_distance">حداقل فاصله ذخیره موقعیت برای همه (متر)</label>
        <input id="location_history_min_distance" type="number" name="location_history_min_distance" min="0" max="100000"
               value="{{ old('location_history_min_distance') }}"
               placeholder="برای بدون تغییر خالی بگذارید" style="width:100%;box-sizing:border-box">
        @error('location_history_min_distance')<div class="err">{{ $message }}</div>@enderror

        <div class="muted" style="font-size:.8rem;margin-top:.4rem">
            اگر فاصله را خالی بگذارید، مقدار فعلی هر کاربر تغییر نمی‌کند.
        </div>

        <div style="margin-top:1rem">
            <button type="submit">اعمال برای همه کاربران</button>
        </div>
    </form>
@endsection
