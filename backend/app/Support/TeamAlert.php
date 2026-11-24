<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ✅ م.11.9 — تنبيهٌ للفريق من أمرٍ مجدول: في السجلّ دائماً (ومنه Sentry)، وفي قناة Telegram إن ضُبطت.
 * فشلُ الإرسال لا يُسقط الأمر: التنبيهُ في السجلّ وصل.
 */
class TeamAlert
{
    public function __construct(private readonly TelegramBackupChannel $telegram) {}

    public function send(string $text): void
    {
        Log::warning($text);

        if (! $this->telegram->configured()) {
            return;
        }

        try {
            $this->telegram->message($text);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
