<?php

namespace App\Support;

use Sentry\Event;
use Sentry\ExceptionDataBag;

/**
 * رسالةُ QueryException تحمل نصَّ SQL بقيمه، أي أسماءَ الطلاب وهواتفهم. تُقطع قبل أن تغادر الخادم:
 * وعدُ سياسة الخصوصية أن يبلغ Sentry موضعُ الخطأ لا بياناتُ الناس.
 */
class SentryScrubber
{
    public static function beforeSend(Event $event): ?Event
    {
        $event->setExceptions(array_map(function (ExceptionDataBag $exception): ExceptionDataBag {
            $exception->setValue(self::clean($exception->getValue()));

            return $exception;
        }, $event->getExceptions()));

        return $event;
    }

    public static function clean(string $message): string
    {
        return (string) preg_replace('/\s*\(Connection:.*$/su', '', $message);
    }
}
