<?php

namespace App\Support;

use App\Enums\PrayerAnchor;
use App\Models\Course;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * قواعدُ نموذج الدوام — واحدةٌ للوحة ولـ`/admin/shifts` في التطبيق، فلا يقبل سطحٌ ما يرفضه الآخر.
 *
 * طرفُ الدوام ساعةٌ ثابتة (`starts_at`/`ends_at`) أو صلاةٌ بإزاحة (`*_anchor` + `*_offset`)، والنهايةُ
 * قد تكون مدّةً بعد البداية (`ends_anchor = duration`).
 */
class ShiftForm
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'starts_anchor' => ['nullable', Rule::enum(PrayerAnchor::class)],
            'starts_offset' => ['nullable', 'integer', 'between:-180,240'],
            'starts_at' => ['nullable', 'required_without:starts_anchor', 'date_format:H:i'],
            'ends_anchor' => ['nullable', Rule::in([...array_column(PrayerAnchor::cases(), 'value'), ShiftSchedule::DURATION])],
            'ends_offset' => ['nullable', 'integer', 'between:-180,600', 'required_if:ends_anchor,'.ShiftSchedule::DURATION],
            'ends_at' => ['nullable', 'required_without:ends_anchor', 'date_format:H:i'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'starts_anchor' => 'صلاة البداية', 'starts_offset' => 'إزاحة البداية', 'starts_at' => 'وقت البداية',
            'ends_anchor' => 'طريقة النهاية', 'ends_offset' => 'إزاحة النهاية أو المدة', 'ends_at' => 'وقت النهاية',
            'weekdays' => 'أيام الدوام',
        ];
    }

    /**
     * الحقولُ المحفوظة: ما لا يخصّ الطريقةَ المختارة يُصفَّر، فلا تبقى إزاحةٌ قديمة تعمل خلف ساعةٍ ثابتة.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function attributesFor(array $validated): array
    {
        $startsAnchor = blank($validated['starts_anchor'] ?? null) ? null : (string) $validated['starts_anchor'];
        $endsAnchor = blank($validated['ends_anchor'] ?? null) ? null : (string) $validated['ends_anchor'];

        return [
            ...collect($validated)->only(['name', 'is_active', 'sort_order'])->all(),
            'starts_anchor' => $startsAnchor,
            'starts_offset' => $startsAnchor === null ? 0 : (int) ($validated['starts_offset'] ?? 0),
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_anchor' => $endsAnchor,
            'ends_offset' => $endsAnchor === null ? 0 : (int) ($validated['ends_offset'] ?? 0),
            'ends_at' => $validated['ends_at'] ?? null,
        ];
    }

    /**
     * النهايةُ بعد البداية — في يوم الحفظ وفي أطول أيام السنة وأقصرها، فمغربُ الصيف المتأخّر لا يقلب
     * دوامَ «من العصر إلى السابعة» في حزيران.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public static function assertEndsAfterStart(array $attributes, Course $course): void
    {
        $shift = (new Shift)->forceFill($attributes);
        $shift->setRelation('course', $course);

        $year = Carbon::today()->year;

        foreach ([Carbon::today(), Carbon::create($year, 6, 21), Carbon::create($year, 12, 21)] as $day) {
            if (ShiftSchedule::endMinutes($shift, $day) <= ShiftSchedule::startMinutes($shift, $day)) {
                throw ValidationException::withMessages([
                    'ends_at' => 'نهاية الدوام يجب أن تكون بعد بدايته (يوم '.$day->toDateString().': '
                        .ShiftSchedule::startsOn($shift, $day).' ← '.ShiftSchedule::endsOn($shift, $day).').',
                ]);
            }
        }
    }
}
