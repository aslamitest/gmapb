@extends('admin.layout')

@section('title', 'تنظیمات گروه‌ها')

@section('content')
    <h1>تنظیمات همه گروه‌ها</h1>

    @if(session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif

    <div class="note">تعداد گروه‌ها: {{ number_format($totalGroups) }}</div>

    <form class="card" method="POST" action="{{ route('admin.groups.settings.update', [], false) }}" style="margin:0;max-width:560px">
        @csrf
        @method('PUT')

        <label for="audio_limit_mode">حداکثر تعداد پیام صوتی</label>
        <select id="audio_limit_mode" name="audio_limit_mode" style="width:100%;box-sizing:border-box">
            <option value="keep" @if(old('audio_limit_mode', 'keep') === 'keep') selected @endif>بدون تغییر</option>
            <option value="default" @if(old('audio_limit_mode') === 'default') selected @endif>استفاده از پیشفرض</option>
            <option value="value" @if(old('audio_limit_mode') === 'value') selected @endif>مقدار سفارشی</option>
        </select>
        <input type="number" min="0" max="100000" name="audio_limit" value="{{ old('audio_limit') }}"
               placeholder="در حالت سفارشی: 0 یا خالی = نامحدود" style="width:100%;box-sizing:border-box;margin-top:.4rem">

        <label for="audio_retention_days_mode">حداکثر نگهداری صوت (روز)</label>
        <select id="audio_retention_days_mode" name="audio_retention_days_mode" style="width:100%;box-sizing:border-box">
            <option value="keep" @if(old('audio_retention_days_mode', 'keep') === 'keep') selected @endif>بدون تغییر</option>
            <option value="default" @if(old('audio_retention_days_mode') === 'default') selected @endif>استفاده از پیشفرض</option>
            <option value="value" @if(old('audio_retention_days_mode') === 'value') selected @endif>مقدار سفارشی</option>
        </select>
        <input type="number" min="0" max="3650" name="audio_retention_days" value="{{ old('audio_retention_days') }}"
               placeholder="در حالت سفارشی: 0 یا خالی = نامحدود" style="width:100%;box-sizing:border-box;margin-top:.4rem">

        <div style="margin-top:1rem">
            <button type="submit">اعمال برای همه گروه‌ها</button>
        </div>
    </form>
@endsection
