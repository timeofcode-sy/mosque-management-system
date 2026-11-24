<?php

namespace App\Queries;

use App\Models\AttendanceSession;
use App\Models\Circle;
use App\Models\Course;
use App\Models\Institute;
use App\Models\Shift;
use App\Models\Student;
use App\Models\Teacher;

/**
 * ✅ م.11.8a — «ابدأ هنا»: ما بقي على المعهد الجديد حتى أوّل تفقّد، محسوباً من بياناته نفسِها لا من علاماتٍ تُحفظ.
 *
 * المديرُ الذي أنشأ معهدَه بنفسه (11.6) يدخل لوحةً فارغة؛ وهذه خطواتُها بالترتيب الذي تحتاجه الشاشات: الدورةُ تُفعَّل
 * قبل أن تعمل الحلقاتُ فيها، والدوامُ قبل الحلقة، والطلابُ قبل التفقّد. والخطوةُ تتمّ حين توجد بياناتُها — فمعهدٌ
 * استورد كلَّ شيءٍ من Excel يجد القائمةَ مكتملةً بلا نقرة.
 */
class OnboardingChecklist
{
    /**
     * @return list<array{key: string, title: string, hint: string, done: bool, route: string}>
     */
    public function steps(Institute $institute): array
    {
        $courseIds = Course::query()->where('institute_id', $institute->id)->pluck('id');

        return [
            [
                'key' => 'course',
                'title' => 'فعّل دورتك الأولى',
                'hint' => 'أُنشئت لك دورةٌ مسودّة: حدّد تواريخها واجعلها الجارية.',
                'done' => Course::query()->where('institute_id', $institute->id)->where('is_current', true)->exists(),
                'route' => 'courses.index',
            ],
            [
                'key' => 'shifts',
                'title' => 'أضف دواماً',
                'hint' => 'أيامُ الحلقات وأوقاتُها: صباحيٌّ أو مسائيّ.',
                'done' => Shift::query()->whereIn('course_id', $courseIds)->exists(),
                'route' => 'shifts.index',
            ],
            [
                'key' => 'circles',
                'title' => 'أضف حلقاتك',
                'hint' => 'كلُّ حلقةٍ في دوامها، ولها أستاذُها وطلابُها.',
                'done' => Circle::query()->where('institute_id', $institute->id)->exists(),
                'route' => 'circles.index',
            ],
            [
                'key' => 'teachers',
                'title' => 'أضف أساتذتك',
                'hint' => 'لكلّ أستاذٍ حسابٌ يُولَّد معه، يدخل به التطبيق.',
                'done' => Teacher::query()->where('institute_id', $institute->id)->exists(),
                'route' => 'teachers.index',
            ],
            [
                'key' => 'students',
                'title' => 'سجّل طلابك',
                'hint' => 'واحداً واحداً، أو استوردهم جميعاً من ملف Excel.',
                'done' => Student::query()->where('institute_id', $institute->id)->exists(),
                'route' => 'students.index',
            ],
            [
                'key' => 'attendance',
                'title' => 'أوّلُ تفقّد',
                'hint' => 'يبدؤه الأستاذُ من التطبيق، أو أنت من «التفقّد» هنا.',
                'done' => AttendanceSession::query()->whereHas('courseCircle', fn ($query) => $query->whereIn('course_id', $courseIds))->exists(),
                'route' => 'attendance.index',
            ],
        ];
    }

    public function complete(Institute $institute): bool
    {
        return collect($this->steps($institute))->every(fn (array $step): bool => $step['done']);
    }
}
