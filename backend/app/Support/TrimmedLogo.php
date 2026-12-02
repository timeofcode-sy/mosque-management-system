<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * شعارُ المعهد بلا هوامشه البيضاء أو الشفّافة — لبطاقة الطالب.
 *
 * شعاراتٌ تُرفع بلوحةٍ واسعةٍ حول الرسم: شعارُ «معهد عمر الفاروق» 2250×1067 والرسمُ في شريطٍ ضيّقٍ وسطها، فإذا
 * وُضعت الصورةُ كلُّها في صندوق البطاقة (≈ 1 سم) صار الرسمُ ملّيمترين. فتُقصّ الهوامشُ مرّةً وتُحفظ نسخةً على
 * القرص العامّ، والأصلُ لا يُمسّ.
 *
 * الحكمُ يُحفظ بمسار الملفّ كـ LogoSilhouette: المسارُ يتجدّد مع كل رفع، فلا يَبلى. وبلا GD أو بصورةٍ لا تُقرأ
 * يعود الأصل.
 */
class TrimmedLogo
{
    public static function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $trimmed = Cache::rememberForever('trimmed-logo:'.$path, fn (): ?string => self::trim($path));

        return Storage::url($trimmed !== null && Storage::disk('public')->exists($trimmed) ? $trimmed : $path);
    }

    private static function trim(string $path): ?string
    {
        $disk = Storage::disk('public');

        if (! function_exists('imagecropauto') || ! $disk->exists($path)) {
            return null;
        }

        $image = @imagecreatefromstring((string) $disk->get($path));

        if ($image === false) {
            return null;
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        // لونُ الهامش لونُ الزاوية — أبيضُ أو شفّاف — بتسامحٍ يبتلع ظلالَ الضغط حول الرسم.
        $cropped = @imagecropauto($image, IMG_CROP_THRESHOLD, 10, imagecolorat($image, 0, 0));

        if ($cropped === false) {
            return null;
        }

        if (imagesx($cropped) === imagesx($image) && imagesy($cropped) === imagesy($image)) {
            return null;
        }

        imagealphablending($cropped, false);
        imagesavealpha($cropped, true);

        ob_start();
        imagepng($cropped, null, 9);
        $bytes = (string) ob_get_clean();

        $target = 'institutes/trimmed/'.sha1($path).'.png';
        $disk->put($target, $bytes);

        return $target;
    }
}
