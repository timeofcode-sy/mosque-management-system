<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\Institute;
use App\Models\Student;
use Database\Seeders\TrialInstituteSeeder;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * أرقامُ «نزلاً» على الرئيسية: أعدادٌ مجمّعة من النظام كلّه، بلا اسمٍ ولا معهدٍ بعينه.
 *
 * تُحفظ ساعةً كي لا يعدّ كلُّ زائرٍ الجداولَ من جديد. والمحذوفُ لا يُعدّ (SoftDeletes).
 *
 * 🔄 1.1.0 — والمعهدُ التجريبي (TrialInstituteSeeder) لا يُعدّ بشيءٍ منه: بياناتُه وهميةٌ تُضخّم الأرقام.
 */
final class PublicStats
{
    public const CACHE_KEY = 'public-stats-v2';

    /** المعاهدُ التي لا تُعدّ — بأسمائها، فالتجريبيُّ يُعرف باسمه (TrialInstituteSeeder::run). */
    public const EXCLUDED_INSTITUTES = [TrialInstituteSeeder::IDENTITY['name']];

    /**
     * @return array<int, array{key: string, label: string, value: int}>
     */
    public static function get(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), function (): array {
            $excluded = Institute::withTrashed()->whereIn('name', self::EXCLUDED_INSTITUTES)->pluck('id');

            [$circles, $students, $attendances] = InstituteDatabase::isPerInstitute()
                ? self::countInstituteFiles($excluded->all())
                : [
                    CourseCircle::query()
                        ->whereNotIn('course_id', Course::withTrashed()->whereIn('institute_id', $excluded)->select('id'))
                        ->count(),
                    Student::query()->whereNotIn('institute_id', $excluded)->count(),
                    Attendance::query()
                        ->whereNotIn('student_id', Student::withTrashed()->whereIn('institute_id', $excluded)->select('id'))
                        ->count(),
                ];

            return [
                ['key' => 'institutes', 'label' => 'المعاهد والمساجد', 'value' => Institute::query()
                    ->where('is_active', true)
                    ->whereNotIn('id', $excluded)
                    ->count()],
                ['key' => 'circles', 'label' => 'الحلقات', 'value' => $circles],
                ['key' => 'students', 'label' => 'الطلاب والطالبات', 'value' => $students],
                ['key' => 'attendances', 'label' => 'سجلّات الحضور', 'value' => $attendances],
            ];
        });
    }

    /**
     * ✅ م.11 — في `per_institute` الحلقاتُ والطلابُ والحضورُ في ملف كل معهد، والمركزيةُ لا تعرف جداولها: يُعدّ كلُّ ملفٍّ
     * وحده ثم تُجمع. وكلُّ ما في الملف لمعهده، فلا حاجة إلى قيد المعهد داخله. الملفُّ الغائب أو المعطوب لا يُسقط الرئيسية.
     *
     * @param  list<int>  $excluded
     * @return array{0: int, 1: int, 2: int}
     */
    private static function countInstituteFiles(array $excluded): array
    {
        $databases = app(InstituteDatabase::class);
        $totals = [0, 0, 0];

        foreach (Institute::query()->whereNotIn('id', $excluded)->get() as $institute) {
            if (! is_file($databases->path($institute))) {
                continue;
            }

            try {
                $counts = $databases->run($institute, fn (): array => [
                    CourseCircle::query()->count(),
                    Student::query()->count(),
                    Attendance::query()->count(),
                ]);
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            foreach ($counts as $index => $count) {
                $totals[$index] += $count;
            }
        }

        return $totals;
    }

    /** نسخةٌ جديدة بلا بيانات لا تعرض أصفاراً على واجهتها. */
    public static function worthShowing(): bool
    {
        return collect(self::get())->sum('value') > 0;
    }
}
