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
            <option value="default" @if(old('location_history_mode') === 'default') selected @endif>استفاده از پیشفرض</option>
            <option value="enable" @if(old('location_history_mode') === 'enable') selected @endif>فعال (سفارشی)</option>
            <option value="disable" @if(old('location_history_mode') === 'disable') selected @endif>غیرفعال (سفارشی)</option>
        </select>

        <label for="location_history_min_distance_mode">حداقل فاصله ذخیره موقعیت برای همه</label>
        <select id="location_history_min_distance_mode" name="location_history_min_distance_mode" style="width:100%;box-sizing:border-box">
            <option value="keep" @if(old('location_history_min_distance_mode', 'keep') === 'keep') selected @endif>بدون تغییر</option>
            <option value="default" @if(old('location_history_min_distance_mode') === 'default') selected @endif>استفاده از پیشفرض</option>
            <option value="value" @if(old('location_history_min_distance_mode') === 'value') selected @endif>مقدار سفارشی</option>
        </select>
        <input id="location_history_min_distance" type="number" name="location_history_min_distance" min="0" max="100000"
               value="{{ old('location_history_min_distance') }}"
               placeholder="مقدار سفارشی (متر)" style="width:100%;box-sizing:border-box;margin-top:.4rem">

        <div class="muted" style="font-size:.8rem;margin-top:.4rem">
            اگر فاصله را خالی بگذارید، مقدار فعلی هر کاربر تغییر نمی‌کند.
        </div>

        <div style="margin-top:1rem">
            <button type="submit">اعمال برای همه کاربران</button>
        </div>
    </form>
@endsection
