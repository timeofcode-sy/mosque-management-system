<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * صورةُ الطالب لبطاقته: نسخةٌ مربّعةٌ صغيرة (≤ 320×320 بصيغة JPEG) بدل الأصل.
 *
 * الصورُ تُحفظ كما رُفعت (حتى 2 ميغابايت، وقد تكون 3000×4000)، وإطارُها على البطاقة نحو 2 سم. فطباعةُ مئاتِ
 * البطاقات تُحمِّل مئاتِ الصور الكبيرة وتفكّها في ذاكرة المتصفح فتنهار. فتُقصّ الصورةُ مربّعةً من وسطها (كما
 * يفعل `object-fit: cover`) وتُصغَّر مرّةً وتُحفظ على القرص العامّ، والأصلُ لا يُمسّ.
 *
 * اسمُ النسخة مشتقٌّ من مسار الأصل، والمسارُ يتجدّد مع كل رفع (ReplaceStoredImage) فلا تبلى النسخة. وبلا GD،
 * أو بصورةٍ لا تُقرأ أو ملفٍّ مفقود، يعود الأصل كما كان.
 */
class CardPhoto
{
    public const SIZE = 320;

    public const QUALITY = 82;

    /** أكبرُ مساحةٍ نفكّها بالبكسل: فوقها نعود إلى الأصل بدل أن نستنزف ذاكرةَ الخادم. */
    private const MAX_PIXELS = 50_000_000;

    public static function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (str_contains($path, '://')) {
            return $path;
        }

        $thumb = self::make($path);

        return Storage::url($thumb ?? $path);
    }

    /**
     * يعيد مسارَ النسخة المصغّرة، فيولّدها إن لم تكن (أو دائماً مع [force])، و null إن تعذّر.
     */
    public static function make(string $path, bool $force = false): ?string
    {
        $disk = Storage::disk('public');
        $target = self::thumbPath($path);

        if (! $force && $disk->exists($target)) {
            return $target;
        }

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg') || ! $disk->exists($path)) {
            return null;
        }

        $bytes = (string) $disk->get($path);
        $info = @getimagesizefromstring($bytes);

        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            return null;
        }

        $source = self::upright($source, $bytes, (string) ($info['mime'] ?? ''));

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $size = min(self::SIZE, $side);

        $thumb = imagecreatetruecolor($size, $size);
        imagefill($thumb, 0, 0, (int) imagecolorallocate($thumb, 255, 255, 255));

        imagecopyresampled(
            $thumb, $source,
            0, 0,
            intdiv($width - $side, 2), intdiv($height - $side, 2),
            $size, $size,
            $side, $side,
        );

        ob_start();
        imagejpeg($thumb, null, self::QUALITY);
        $jpeg = (string) ob_get_clean();

        if ($jpeg === '') {
            return null;
        }

        $disk->put($target, $jpeg);

        return $target;
    }

    /** يحذف نسخةَ صورةٍ حُذفت أو استُبدلت. */
    public static function forget(?string $path): void
    {
        if ($path === null || $path === '' || str_contains($path, '://')) {
            return;
        }

        Storage::disk('public')->delete(self::thumbPath($path));
    }

    public static function thumbPath(string $path): string
    {
        return 'card-thumbs/'.sha1($path).'.jpg';
    }

    /**
     * المتصفحُ يطبّق اتجاهَ EXIF على الصورة، و GD لا يفعل: فصورُ الجوال العمودية تخرج مقلوبةً إن لم نُدرها هنا.
     */
    private static function upright(\GdImage $image, string $bytes, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data') || ! function_exists('imagerotate')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $degrees = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($degrees === 0) {
            return $image;
        }

        return @imagerotate($image, $degrees, 0) ?: $image;
    }
}
