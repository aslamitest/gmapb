<?php

namespace App\Support;

use RuntimeException;

class AdminAuth
{
    // تنظیمات را مستقیم از فایل می‌خوانیم تا حتی پس از config:cache، ویرایش خط
    // 'password_hash' برای بازیابی رمز فوراً اثر کند.
    public static function path(): string
    {
        return base_path('config/admin.php');
    }

    public static function settings(): array
    {
        $settings = require self::path();

        return [
            'default_password' => (string) ($settings['default_password'] ?? ''),
            'password_hash' => (string) ($settings['password_hash'] ?? ''),
        ];
    }

    public static function usingDefaultPassword(): bool
    {
        return self::settings()['password_hash'] === '';
    }

    public static function recoveryPath(): string
    {
        return storage_path('app/admin-recovery.txt');
    }

    public static function verify(?string $password): bool
    {
        if ($password === null || $password === '') {
            return false;
        }

        $recovery = self::recoveryPassword();
        if ($recovery !== null && hash_equals($recovery, $password)) {
            return true;
        }

        $settings = self::settings();

        if ($settings['password_hash'] === '') {
            return $settings['default_password'] !== ''
                && hash_equals($settings['default_password'], $password);
        }

        return password_verify($password, $settings['password_hash']);
    }

    private static function recoveryPassword(): ?string
    {
        $path = self::recoveryPath();
        if (!is_file($path)) {
            return null;
        }

        $value = trim((string) file_get_contents($path));

        return $value === '' ? null : $value;
    }

    public static function storePassword(string $password): void
    {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $default = self::settings()['default_password'];

        if (preg_match('/["\\\\]/', $hash . $default)) {
            throw new RuntimeException('Invalid characters in admin password config.');
        }

        $file = self::path();
        $tmp = $file . '.tmp';

        file_put_contents($tmp, self::template($default, $hash));
        chmod($tmp, 0644);
        rename($tmp, $file);
    }

    private static function template(string $default, string $hash): string
    {
        return <<<PHP
        <?php

        return [
            /*
            | رمز عبور پیش‌فرض (بازیابی) پنل مدیریت.
            | اگر رمز عبور را فراموش کردید، کافی است خط پایین در همین فایل را به مقدار خالی
            | برگردانید:  'password_hash' => '',  تا پنل دوباره با رمز پیش‌فرض باز شود.
            | سپس از بخش «رمز عبور» پنل، رمز جدید ذخیره کنید.
            | بهتر است این رمز پیش‌فرض را هم به یک رمز دلخواه تغییر دهید.
            */
            'default_password' => '{$default}',

            // این خط توسط خود پنل مدیریت هنگام ذخیره‌ی رمز جدید نوشته می‌شود.
            'password_hash' => '{$hash}',
        ];

        PHP;
    }
}
