# GMap منطقی (نقشه‌ی گروهی) — نسخه اندروید

این پوشش اندرویدی، سرویس اصلی اپلیکیشن را در دستگاه می‌سازد و به سمت سرور
گیت‌هاب متصل می‌شود. فرض بر این است که کلاینت اپلیکیشن (دسته‌بندی، فرم ورود، نقشه، صدا، مسیر)
از سمت سرور زده شده است.

## بیلد

- کارت پدر: `android-gmap/`
- دستور بیلد:

```bash
./gradlew assembleRelease
```

- خروجی:

```text
app/build/outputs/apk/release/app-release.apk
```

## استفاده

۱. کلید نقشه را در `app/src/main/res/values/strings.xml` به `google_maps_key` تنظیم کنید.
۲. APK را بیلد کنید و نصب کنید.
۳. ورود به گروه: نام گروه، کد تایید، نام عضو.
۴. نقشهٔ زنده با `POST /group/{group}/sync` همگام‌سازی می‌شود.
۵. ضبط صدا به `POST /group/{group}/audio` و لیست صداهاست به `GET /group/{group}/audio/all`.
۶. مسیرها با `POST /group/{group}/route`، `GET /group/{group}/route/geometry`،
   `GET /group/{group}/route/streets`، `DELETE /group/{group}/route` مدیریت می‌شوند.

## ردیابی

This workflow builds the release APK and deploys to production.
