@extends('admin.layout')

@section('title', 'تنظیمات پیشفرض')

@section('content')
    <h1>تنظیمات پیشفرض کاربران و گروه‌ها</h1>

    @if(session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif

    <div class="note">
        این مقادیر برای کاربرها و گروه‌هایی اعمال می‌شود که گزینه «پیشفرض» را انتخاب کرده باشند.
    </div>

    <form class="card" method="POST" action="{{ route('admin.settings.update', [], false) }}" style="margin:0;max-width:560px">
        @csrf
        @method('PUT')

        <h2 style="font-size:1rem;margin:0 0 .6rem">پیشفرض کاربران</h2>

        <label for="default_location_history_enabled">ذخیره موقعیت پیشفرض</label>
        <select id="default_location_history_enabled" name="default_location_history_enabled" style="width:100%;box-sizing:border-box">
            <option value="1" @if(old('default_location_history_enabled', (int) $settings->default_location_history_enabled) == 1) selected @endif>فعال</option>
            <option value="0" @if(old('default_location_history_enabled', (int) $settings->default_location_history_enabled) == 0) selected @endif>غیرفعال</option>
        </select>
        @error('default_location_history_enabled')<div class="err">{{ $message }}</div>@enderror

        <label for="default_location_history_min_distance">حداقل فاصله پیشفرض ذخیره موقعیت (متر)</label>
        <input id="default_location_history_min_distance" type="number" min="0" max="100000" name="default_location_history_min_distance"
               value="{{ old('default_location_history_min_distance', $settings->default_location_history_min_distance) }}"
               style="width:100%;box-sizing:border-box" required>
        @error('default_location_history_min_distance')<div class="err">{{ $message }}</div>@enderror

        <label for="location_sync_interval">فاصله ارسال موقعیت (ثانیه)</label>
        <input id="location_sync_interval" type="number" min="5" max="3600" name="location_sync_interval"
               value="{{ old('location_sync_interval', $settings->location_sync_interval ?? 10) }}"
               style="width:100%;box-sizing:border-box" required>
        @error('location_sync_interval')<div class="err">{{ $message }}</div>@enderror

        <h2 style="font-size:1rem;margin:1.2rem 0 .6rem">پیشفرض گروه‌ها</h2>

        <label for="default_audio_limit">حداکثر تعداد پیشفرض پیام صوتی</label>
        <input id="default_audio_limit" type="number" min="0" max="100000" name="default_audio_limit"
               value="{{ old('default_audio_limit', $settings->default_audio_limit) }}"
               placeholder="0 یا خالی = نامحدود" style="width:100%;box-sizing:border-box">
        @error('default_audio_limit')<div class="err">{{ $message }}</div>@enderror

        <label for="default_audio_retention_days">حداکثر نگهداری پیشفرض صوت (روز)</label>
        <input id="default_audio_retention_days" type="number" min="0" max="3650" name="default_audio_retention_days"
               value="{{ old('default_audio_retention_days', $settings->default_audio_retention_days) }}"
               placeholder="0 یا خالی = نامحدود" style="width:100%;box-sizing:border-box">
        @error('default_audio_retention_days')<div class="err">{{ $message }}</div>@enderror

        <div style="margin-top:1rem">
            <button type="submit">ذخیره تنظیمات پیشفرض</button>
        </div>
    </form>
@endsection
