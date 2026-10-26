<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * هل يُرسم شعارُ المعهد في السمة الليلية ظِلّاً برونزيّاً؟
 *
 * شعاراتُ المعاهد ملوّنةٌ لأرضيةٍ فاتحة — حروفُ «معهد عمر» عنّابيةٌ لا تُرى على الأخضر الداكن. واللوحةُ
 * البيضاء خلفه تُريه لكنها رقعةٌ ناشزة في السمة. فالشعارُ ذو الخلفية الشفّافة يُرسم ليلاً بقناعٍ بلون
 * البرونز — كما يُرسم شعارُ نزلاً نفسُه — ويبقى ملوّناً نهاراً. أمّا ذو الخلفية المصمتة (JPG، أو PNG
 * بلا شفافية) فقناعُه مستطيلٌ أصمّ، فيبقى على لوحته.
 *
 * الحكمُ يُحفظ بمسار الملفّ: المسارُ يتجدّد مع كل رفع (ReplaceStoredImage · InstituteForm)، فلا يَبلى.
 */
class LogoSilhouette
{
    public static function fits(?string $path): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        return Cache::rememberForever('logo-silhouette:'.$path, fn (): bool => self::hasTransparentCorners($path));
    }

    /**
     * الزوايا الأربع تكفي: خلفيةُ الشعار المصمتة تملؤها، والشفّافةُ تتركها فارغة.
     */
    private static function hasTransparentCorners(string $path): bool
    {
        $disk = Storage::disk('public');

        if (! function_exists('imagecreatefromstring') || ! $disk->exists($path)) {
            return false;
        }

        $image = @imagecreatefromstring((string) $disk->get($path));

        if ($image === false) {
            return false;
        }

        $right = imagesx($image) - 1;
        $bottom = imagesy($image) - 1;

        foreach ([[0, 0], [$right, 0], [0, $bottom], [$right, $bottom]] as [$x, $y]) {
            $color = imagecolorat($image, $x, $y);
            $alpha = imageistruecolor($image) ? ($color >> 24) & 0x7F : imagecolorsforindex($image, $color)['alpha'];

            if ($alpha < 100) {
                return false;
            }
        }

        return true;
    }
}
