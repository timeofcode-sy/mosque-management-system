<?php

namespace App\Support;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * ✅ م.11.4 — قناةُ Telegram الخاصّة التي تتلقّى النسخَ الاحتياطية (Bot API).
 *
 * الأرشيفُ يصلها **مشفَّراً** (CreateBackup و BackUpInstituteFiles يرفضان الإرسالَ بلا BACKUP_PASSWORD): البياناتُ تحمل
 * أسماءَ قاصرين وأرقامَ أهاليهم، والقناةُ خارج الخادم.
 *
 * وما زاد على `part_bytes` يُقسم أجزاءً ثنائيةً متتالية (`.zip.001` و`.zip.002`…) — الصيغةُ التي يجمعها 7-Zip
 * بفتح الجزء الأوّل وحده. فلا حاجةَ لأداة تقسيمٍ على الخادم ولا عند الاستعادة.
 */
class TelegramBackupChannel
{
    public function configured(): bool
    {
        return filled(config('backup.telegram.token')) && filled(config('backup.telegram.chat_id'));
    }

    /**
     * يرسل الأرشيفَ (أجزاءً إن لزم) ويعيد معرّفاتِ رسائله.
     *
     * @return list<int>
     */
    public function send(string $archivePath, string $caption): array
    {
        $parts = $this->split($archivePath);
        $messageIds = [];

        try {
            foreach ($parts as $index => $part) {
                if ($index > 0) {
                    Sleep::usleep(max(0, (int) config('backup.telegram.pause_ms')) * 1000);
                }

                $label = count($parts) > 1 ? ' · الجزء '.($index + 1).' من '.count($parts) : '';
                $response = Http::timeout(300)
                    ->retry(3, 5000, throw: false)
                    ->attach('document', (string) file_get_contents($part['path']), $part['name'])
                    ->post($this->endpoint('sendDocument'), [
                        'chat_id' => (string) config('backup.telegram.chat_id'),
                        'caption' => mb_substr($caption.$label, 0, 1000),
                    ]);

                $messageIds[] = $this->messageId($response);
            }
        } finally {
            foreach ($parts as $part) {
                if ($part['temporary']) {
                    @unlink($part['path']);
                }
            }
        }

        return $messageIds;
    }

    /**
     * رسالةٌ نصّية تثبت أن البوتَ يكتب في القناة — `mousqe:backup --telegram-test`.
     */
    public function test(string $text): int
    {
        return $this->message($text);
    }

    /**
     * ✅ م.11.9 — رسالةٌ نصّية إلى القناة: تنبيهاتُ السعة والمعاهد الخاملة تصل الفريقَ حيث تصله النسخ.
     */
    public function message(string $text): int
    {
        return $this->messageId(Http::timeout(30)->asForm()->post($this->endpoint('sendMessage'), [
            'chat_id' => (string) config('backup.telegram.chat_id'),
            'text' => $text,
        ]));
    }

    /**
     * @return list<array{path: string, name: string, temporary: bool}>
     */
    private function split(string $archivePath): array
    {
        $size = (int) filesize($archivePath);
        $limit = max(1024, (int) config('backup.telegram.part_bytes'));

        if ($size <= $limit) {
            return [['path' => $archivePath, 'name' => basename($archivePath), 'temporary' => false]];
        }

        $source = fopen($archivePath, 'rb');
        $parts = [];

        if ($source === false) {
            throw new RuntimeException("تعذّر فتحُ {$archivePath}");
        }

        try {
            for ($index = 1; ! feof($source); $index++) {
                $chunk = (string) fread($source, $limit);

                if ($chunk === '') {
                    break;
                }

                $name = basename($archivePath).'.'.str_pad((string) $index, 3, '0', STR_PAD_LEFT);
                $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.bin2hex(random_bytes(4)).'-'.$name;
                file_put_contents($path, $chunk);
                $parts[] = ['path' => $path, 'name' => $name, 'temporary' => true];
            }
        } finally {
            fclose($source);
        }

        return $parts;
    }

    private function messageId(Response $response): int
    {
        if (! $response->successful() || $response->json('ok') !== true) {
            // الرمزُ لا يظهر في الرسالة: الخطأُ يُسجَّل في Sentry ويُطبع في سجلّ النشر.
            throw new RuntimeException('رفض Telegram الإرسال: '.($response->json('description') ?? 'HTTP '.$response->status()));
        }

        return (int) $response->json('result.message_id');
    }

    private function endpoint(string $method): string
    {
        return 'https://api.telegram.org/bot'.config('backup.telegram.token').'/'.$method;
    }
}
