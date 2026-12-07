<?php

namespace App\Support;

use App\Enums\Gender;
use App\Models\Institute;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * قواعد نموذج المعهد وتطبيقه على النموذج — تشترك فيهما شاشتا «بيانات المعهد»
 * و«المعاهد».
 *
 * الحقول موحّدة في x-institute-form-fields، والقواعد والحفظ هنا: لو بقيت مكرّرة في
 * الشاشتين لاختلفت إحداهما عن الأخرى عند أوّل تعديل، وصار للمعهد نموذجان.
 */
class InstituteForm
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'card_logo_png' => ['nullable', 'mimes:png', 'max:2048'],
            'card_logo_jpg' => ['nullable', 'mimes:jpg,jpeg', 'max:2048'],
            'theme.primary' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'theme.secondary' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'theme.surface' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'attendance.late_grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'sabr.pass_mark' => ['required', 'integer', 'min:0', 'max:100'],
            // nullable: عميلٌ أقدم لا يبعثه، فيبقى على ما كان.
            'students.default_gender' => ['nullable', Rule::enum(Gender::class)],
            // nullable: عميلٌ أقدم لا يبعثها، فتبقى على ما كانت.
            'points.teacher_daily_limit' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'points.quran_hifz_per_page' => ['required', 'numeric', 'min:0', 'max:1000'],
            'points.quran_tilawah_per_page' => ['required', 'numeric', 'min:0', 'max:1000'],
            'points.hadith_per_item' => ['required', 'numeric', 'min:0', 'max:1000'],
            'points.mutun_per_bayt' => ['required', 'numeric', 'min:0', 'max:1000'],
            // nullable: عميلٌ أقدم لا يبعثها، فتبقى على الافتراضي.
            'points.quran_exam_per_juz' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'points.attendance.*' => ['required', 'numeric', 'min:-100', 'max:100'],
            'points.grade_multiplier.*' => ['required', 'numeric', 'min:0', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'points.quran_hifz_per_page' => 'نقاط صفحة الحفظ',
            'points.quran_tilawah_per_page' => 'نقاط صفحة التلاوة',
            'points.hadith_per_item' => 'نقاط الحديث الواحد',
            'points.mutun_per_bayt' => 'نقاط البيت الواحد',
            'points.quran_exam_per_juz' => 'نقاط سبر الجزء',
            'points.teacher_daily_limit' => 'حدّ الأستاذ اليومي من النقاط',
            'theme.primary' => 'اللون الأساسي',
            'theme.secondary' => 'اللون الثانوي',
            'theme.surface' => 'لون الأرضية',
            'attendance.late_grace_minutes' => 'فترة السماح',
            'sabr.pass_mark' => 'علامة النجاح في السبر',
            'students.default_gender' => 'الجنس الافتراضي للطلاب',
        ];
    }

    /**
     * الحقول جاهزةً للإسناد على النموذج، والشعارُ مخزَّناً إن رُفع.
     *
     * الإعدادات الأخرى في العمود تبقى كما هي — تُستبدل المفاتيح المعروضة في النموذج
     * وحدها (points · theme · attendance · sabr · students)، فإضافةُ مفتاحٍ لاحقاً لا تمسح ما قبله.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $points
     * @return array<string, mixed>
     */
    public static function attributesFor(?Institute $institute, array $validated, array $points, UploadedFile|TemporaryUploadedFile|null $logo = null, UploadedFile|TemporaryUploadedFile|null $cardLogoPng = null, UploadedFile|TemporaryUploadedFile|null $cardLogoJpg = null): array
    {
        $theme = InstituteTheme::fromArray((array) ($validated['theme'] ?? []))->toArray();
        $attendance = AttendanceSettings::for(null)->toArray();
        $attendance['late_grace_minutes'] = (int) data_get($validated, 'attendance.late_grace_minutes', 0);
        $sabr = SabrSettings::for(null)->toArray();
        $sabr['pass_mark'] = (int) data_get($validated, 'sabr.pass_mark', $sabr['pass_mark']);

        $students = StudentSettings::fromArray([
            ...StudentSettings::for($institute)->toArray(),
            ...array_filter((array) ($validated['students'] ?? []), fn ($value) => $value !== null),
        ])->toArray();

        unset($validated['logo'], $validated['card_logo_png'], $validated['card_logo_jpg'], $validated['points'], $validated['theme'], $validated['attendance'], $validated['sabr'], $validated['students']);

        $attributes = [
            ...$validated,
            'settings' => [
                ...(array) $institute?->settings,
                'points' => $points,
                'theme' => $theme,
                'attendance' => $attendance,
                'sabr' => $sabr,
                'students' => $students,
            ],
        ];

        if ($logo !== null) {
            $attributes['logo_path'] = $logo->store('institutes', 'public');
        }
        if ($cardLogoPng !== null) {
            $attributes['card_logo_png_path'] = $cardLogoPng->store('institutes/card-logos', 'public');
        }
        if ($cardLogoJpg !== null) {
            $attributes['card_logo_jpg_path'] = $cardLogoJpg->store('institutes/card-logos', 'public');
        }

        return $attributes;
    }
}
