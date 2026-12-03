@extends('admin.layout')

@section('title', 'رمز عبور')

@section('content')
    <h1>رمز عبور پنل مدیریت</h1>

    @if($usingDefault)
        <div class="note">
            پنل اکنون با <b>رمز پیش‌فرض</b> باز می‌شود (هنوز رمزی ذخیره نکرده‌اید یا خط
            <code>password_hash</code> در <code>config/admin.php</code> خالی است).
            با ذخیره‌ی رمز جدید، هش آن در همان فایل نوشته می‌شود.
        </div>
    @endif

    @if(isset($saved))
        <div class="ok">{{ $saved }}</div>
    @endif

    <form class="card" method="POST" action="{{ route('admin.password.update', [], false) }}" style="margin:0">
        @csrf
        @method('PUT')

        <label for="current_password">رمز فعلی</label>
        <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
        @error('current_password')<div class="err">{{ $message }}</div>@enderror

        <label for="password">رمز جدید (حداقل ۶ کاراکتر)</label>
        <input type="password" id="password" name="password" autocomplete="new-password" required>
        @error('password')<div class="err">{{ $message }}</div>@enderror

        <label for="password_confirmation">تکرار رمز جدید</label>
        <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required>

        <button type="submit">ذخیره‌ی رمز جدید</button>
    </form>

    <div class="note" style="margin-top:1.2rem">
        بازیابی رمز فراموش‌شده: رمز دلخواه را در فایل متنی
        <code>storage/app/admin-recovery.txt</code> بنویسید تا همان لحظه به‌عنوان رمز
        ورود پذیرفته شود؛ سپس وارد همین صفحه شوید، رمز جدید را ذخیره کنید و آن فایل را پاک کنید.
        روش جایگزین: در <code>config/admin.php</code> مقدار <code>'password_hash'</code> را خالی کنید
        تا رمز پیش‌فرض همان فایل فعال شود.
    </div>
@endsection
