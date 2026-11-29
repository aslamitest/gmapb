<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | مسیریابی (OSRM)
    |--------------------------------------------------------------------------
    |
    | سرویس عمومی OSRM رایگان است و کلید نمی‌خواهد، ولی برای استفاده‌ی تولیدی و
    | ترافیک خودکار محدودیت دارد. برای سرور خودی این مقدار را عوض کنید.
    |
    */

    'osrm' => [
        'base' => env('OSRM_BASE_URL', 'https://router.project-osrm.org'),
        'timeout' => (int) env('OSRM_TIMEOUT', 6),
        'connect_timeout' => (int) env('OSRM_CONNECT_TIMEOUT', 3),
        // تعداد تلاش برای هر درخواست: خطای گذرای سرویس مسیریابی نباید مسیر را بی‌هندسه بگذارد.
        'retries' => (int) env('OSRM_RETRIES', 2),
        'retry_backoff_ms' => (int) env('OSRM_RETRY_BACKOFF_MS', 200),
        // چند مسیر جایگزین از سرویس بخواه تا سریع‌ترینِ آن‌ها انتخاب شود.
        'alternatives' => (int) env('OSRM_ALTERNATIVES', 2),
    ],

];
