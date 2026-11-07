<?php

use App\Support\SentryScrubber;

/**
 * تقاريرُ أعطال الخادم — تعمل حين يُضبط SENTRY_LARAVEL_DSN، وبدونه لا يُرسل شيء.
 * وما لا يُذكر هنا يبقى على افتراض الحزمة. والخصوصيةُ كما في التطبيقات: لا مستخدمَ ولا IP ولا قيمَ SQL.
 */
return [
    'dsn' => env('SENTRY_LARAVEL_DSN'),
    'release' => env('SENTRY_RELEASE'),
    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV')),
    'send_default_pii' => false,
    'traces_sample_rate' => null,
    'before_send' => [SentryScrubber::class, 'beforeSend'],
];
