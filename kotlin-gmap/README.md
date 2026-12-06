# GMap Android

این اپ یک WebView ساده است که برنامه وب گروهی را در `https://gmap.ac9.ir/` نمایش می‌دهد.

## قابلیت‌ها
- نمایش نقشه گروهی وب داخل اپ
- درخواست دسترسی موقعیت مکانی برای Geolocation وب‌ویو
- درخواست دسترسی میکروفون برای ضبط/ارسال پیام صوتی

## ساخت APK
```bash
cd android-gmap
./gradlew assembleRelease
```

خروجی: `app/build/outputs/apk/release/app-release.apk`
