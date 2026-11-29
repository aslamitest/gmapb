<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OsrmRouteService
{
    // ۵ رقم اعشار ≈ یک متر: برای نقطه‌ی انتخاب‌شده با کلیک کافی است و باعث می‌شود
    // کلید کش و آدرس درخواست canonical بمانند (۳۵.۷ و ۳۵.۷۰۰۰۰۰ یک مسیر حساب شوند).
    public const PRECISION = 5;

    /**
     * هندسه‌ی مسیر روی خیابان‌ها.
     *
     * اگر سرویس چند مسیر جایگزین برگرداند، مسیر برگزیده همان است که از همه زودتر به
     * مقصد می‌رسد و در تساوتِ زمان، مسافت کوتاه‌تری دارد.
     *
     * @param  array  $points  [[lat, lng], ...]
     * @return array|null  {coords: [[lat,lng],…], distance: float, duration: float}
     */
    public static function fetch(array $points): ?array
    {
        $coords = self::canonical($points);

        if (count($coords) < 2) {
            return null;
        }

        $key = self::key($coords);

        if (Cache::has("osrm:fail:{$key}")) {
            return null;
        }

        $route = Cache::remember("osrm:route:{$key}", now()->addDays(7), function () use ($coords, $key) {
            return self::call($coords, [
                // full به‌جای simplified: خط مسیر باید واقعاً از کوچه‌ها بگذرد، نه اینکه
                // بین دو رأس دور، راست برود.
                'overview' => 'full',
                'geometries' => 'geojson',
                'steps' => 'false',
                'annotations' => 'false',
                'alternatives' => (int) config('services.osrm.alternatives', 2),
            ], $key, true);
        });

        if (!$route) {
            return null;
        }

        return [
            // اینجا ترتیب به عرض،طول برگردانده می‌شود تا هیچ جای دیگر جابه‌جا نشود.
            'coords' => array_map(
                fn($pair) => [round((float) $pair[1], self::PRECISION), round((float) $pair[0], self::PRECISION)],
                $route['geometry']['coordinates']
            ),
            'distance' => (float) ($route['distance'] ?? 0),
            'duration' => (float) ($route['duration'] ?? 0),
        ];
    }

    /**
     * نام خیابان‌های مسیر، به همان ترتیبی که پشت سر هم طی می‌شوند.
     *
     * @param  array  $points  [[lat, lng], ...]
     * @return array|null  {summary: string, streets: [{name, distance}, ...]}
     */
    public static function streets(array $points): ?array
    {
        $coords = self::canonical($points);

        if (count($coords) < 2) {
            return null;
        }

        $key = self::key($coords);

        if (Cache::has("osrm:fail:{$key}")) {
            return null;
        }

        $route = Cache::remember("osrm:streets:{$key}", now()->addDays(7), function () use ($coords, $key) {
            // overview=false چون هندسه لازم نیست و مراحل مسیر را می‌خواهیم.
            // alternatives مثل fetch است تا فهرست خیابان‌ها همان مسیرِ رسم‌شده را نشان دهد.
            return self::call($coords, [
                'overview' => 'false',
                'geometries' => 'geojson',
                'steps' => 'true',
                'annotations' => 'false',
                'alternatives' => (int) config('services.osrm.alternatives', 2),
            ], $key);
        });

        return $route ? self::reduce($route) : null;
    }

    /**
     * @param  array  $points  [[lat, lng], ...] به همان ترتیب: مبدأ، نقاط میانی، مقصد
     * @return array [[lat, lng], ...] با اعشار گرد شده و بدون نقطه‌ی تکراری پشت‌سرهم
     */
    public static function canonical(array $points): array
    {
        $coords = [];

        foreach ($points as $point) {
            $formatted = [
                sprintf('%.'.self::PRECISION.'f', (float) $point[0]),
                sprintf('%.'.self::PRECISION.'f', (float) $point[1]),
            ];

            if ($coords !== [] && $coords[count($coords) - 1] === $formatted) {
                continue;
            }

            $coords[] = $formatted;
        }

        return $coords;
    }

    private static function key(array $coords): string
    {
        return sha1(implode('|', array_map(fn($c) => $c[0].','.$c[1], $coords)));
    }

    private static function call(array $coords, array $query, string $key, bool $requireGeometry = false): ?array
    {
        // آدرس OSRM مختصات را به ترتیب طول،عرض می‌خواهد و همان‌طور هم برمی‌گرداند.
        $path = implode(';', array_map(fn($c) => $c[1].','.$c[0], $coords));
        $url = self::base().'/route/v1/driving/'.$path;

        $attempts = max(1, (int) config('services.osrm.retries', 2));
        $backoff = max(0, (int) config('services.osrm.retry_backoff_ms', 200));
        $reason = 'no attempt made';

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            if ($attempt > 1) {
                // یک تلاش دوباره‌ی کوتاه، چون بیشتر خرابی‌های سرویس مسیریابی گذرا هستند.
                usleep($backoff * 1000 * (2 ** ($attempt - 2)));
            }

            try {
                // در Laravel 8 متد connectTimeout روی PendingRequest نیست، پس به‌صورت گزینه‌ی
                // گازل فرستاده می‌شود تا درخواست آویزان نماند.
                $response = Http::timeout((int) config('services.osrm.timeout', 6))
                    ->withOptions(['connect_timeout' => (int) config('services.osrm.connect_timeout', 3)])
                    ->get($url, $query);
            } catch (Throwable $e) {
                $reason = get_class($e).': '.$e->getMessage();

                continue;
            }

            if ($response->successful() && $response->json('code') === 'Ok') {
                $route = self::best($response->json('routes', []), $requireGeometry);

                if ($route !== null) {
                    return $route;
                }

                $reason = $requireGeometry
                    ? 'Ok but payload has no route with geometry'
                    : 'Ok but payload has no route';

                continue;
            }

            $reason = 'HTTP '.$response->status().' code '.(string) $response->json('code');

            // بی‌مسیری و ورودی نامعتبر بازمحاسبه نمی‌شوند؛ تازه‌کردن درخواست فقط وقت موبایل
            // را می‌گیرد. فقط خطای سرویس (۵۰۰، ۴۲۹، Internal_Server_Error) قابل تکرار است.
            $retriable = $response->status() >= 500 || $response->status() === 429
                || (string) $response->json('code') === 'Internal_Server_Error';

            if (!$retriable) {
                break;
            }
        }

        Log::warning('OSRM routing failed', [
            'key' => $key,
            'reason' => $reason,
            'attempt' => $attempt,
            'base' => self::base(),
        ]);

        // سرویس پایین است: برای همین مسیر چند دقیقه هیچ درخواستی فرستاده نمی‌شود.
        // خیلی بلند نباشد، چون مرورگر با فاصله‌های ۳ تا ۴۵ ثانیه تلاش دوباره می‌کند.
        Cache::put("osrm:fail:{$key}", 1, now()->addSeconds(30));

        return null;
    }

    /**
     * از میان مسیرهای پیشنهادی، سریع‌ترین و در تساوتِ زمان کوتاه‌ترین را برمی‌گرداند.
     *
     * @param  array  $routes  آرایه‌ی routes پاسخ OSRM
     * @param  bool  $requireGeometry  برای فهرست خیابان‌ها هندسه نمی‌آید، پس نباید ملاک باشد
     * @return array|null  همان مسیر انتخاب‌شده
     */
    private static function best(array $routes, bool $requireGeometry = false): ?array
    {
        $best = null;
        $bestDuration = 0.0;
        $bestDistance = 0.0;

        foreach ($routes as $route) {
            if (!is_array($route)) {
                continue;
            }

            if ($requireGeometry && !isset($route['geometry']['coordinates'])) {
                continue;
            }

            $duration = (float) ($route['duration'] ?? 0);
            $distance = (float) ($route['distance'] ?? 0);

            if ($best === null || $duration < $bestDuration - 0.01
                || (abs($duration - $bestDuration) <= 0.01 && $distance < $bestDistance - 0.01)) {
                $best = $route;
                $bestDuration = $duration;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /**
     * مراحل پیاپیِ هم‌نام به یک خیابان جمع می‌شوند و مرحله‌های بی‌نام حذف می‌شوند،
     * تا فهرست کوتاه و خوانا بماند و حجم پاسخ به مرورگر چند مگابایت نشود.
     */
    private static function reduce(array $route): ?array
    {
        $streets = [];

        foreach ($route['legs'] ?? [] as $leg) {
            foreach ($leg['steps'] ?? [] as $step) {
                $name = trim((string) ($step['name'] ?? ''));

                if ($name === '') {
                    continue;
                }

                $last = count($streets) - 1;

                if ($last >= 0 && $streets[$last]['name'] === $name) {
                    $streets[$last]['distance'] += (float) ($step['distance'] ?? 0);
                } else {
                    $streets[] = ['name' => $name, 'distance' => (float) ($step['distance'] ?? 0)];
                }
            }
        }

        if (!$streets) {
            return null;
        }

        return [
            'summary' => (string) ($route['summary'] ?? ''),
            'streets' => $streets,
        ];
    }

    private static function base(): string
    {
        return rtrim((string) config('services.osrm.base', 'https://router.project-osrm.org'), '/');
    }
}
