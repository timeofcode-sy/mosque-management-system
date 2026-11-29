<?php

namespace App\Support;

use App\Models\Student;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * ✅ م.12.2 — رمزُ QR على بطاقة الطالب: `nuzuln://s/<students.uuid>`.
 *
 * الـuuid لا رقمُ المعرّف: فريدٌ عالمياً، وعلى كل جهازٍ بعد المزامنة فيُقرأ المسحُ دون اتصال، ولا يُخمَّن. ونظيرُ
 * القراءة في التطبيقات `parseStudentQr` في mousqe_core، وفي اللوحة StudentQr::studentUuid.
 *
 * المكتبةُ bacon/bacon-qr-code تصل بـ Fortify (رموزُ التحقّق بخطوتين)، فلا اعتمادية جديدة.
 */
class StudentQr
{
    public const string PREFIX = 'nuzuln://s/';

    public static function payload(Student $student): string
    {
        return self::PREFIX.$student->uuid;
    }

    /**
     * SVG بلا ترويسة XML، ليُضمَّن في الصفحة مباشرة. اللونُ لونُ المعهد على أبيض.
     */
    public static function svg(Student $student, int $size = 160, string $color = '#0F5132'): string
    {
        [$red, $green, $blue] = sscanf(ltrim($color, '#'), '%02x%02x%02x') ?: [15, 81, 50];

        $svg = (new Writer(new ImageRenderer(
            new RendererStyle($size, 0, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb((int) $red, (int) $green, (int) $blue))),
            new SvgImageBackEnd,
        )))->writeString(self::payload($student));

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }

    /**
     * ما يُقرأ من حقل الإدخال في صفحة التسجيل: رمزُ البطاقة (يكتبه قارئُ الباركود كأنه لوحةُ مفاتيح) أو uuid مجرّد.
     * و null لما ليس رمزاً — فيُعامَل بحثاً بالاسم أو برقم المعرّف.
     */
    public static function studentUuid(string $input): ?string
    {
        $input = trim($input);

        if (str_starts_with(strtolower($input), self::PREFIX)) {
            $input = substr($input, strlen(self::PREFIX));
        }

        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $input) ? strtolower($input) : null;
    }
}
