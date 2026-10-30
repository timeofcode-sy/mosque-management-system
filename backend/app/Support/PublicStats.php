<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\Institute;
use App\Models\Student;
use Database\Seeders\TrialInstituteSeeder;
use Illuminate\Support\Facades\Cache;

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

            return [
                ['key' => 'institutes', 'label' => 'المعاهد والمساجد', 'value' => Institute::query()
                    ->where('is_active', true)
                    ->whereNotIn('id', $excluded)
                    ->count()],
                ['key' => 'circles', 'label' => 'الحلقات', 'value' => CourseCircle::query()
                    ->whereNotIn('course_id', Course::withTrashed()->whereIn('institute_id', $excluded)->select('id'))
                    ->count()],
                ['key' => 'students', 'label' => 'الطلاب والطالبات', 'value' => Student::query()
                    ->whereNotIn('institute_id', $excluded)
                    ->count()],
                ['key' => 'attendances', 'label' => 'سجلّات الحضور', 'value' => Attendance::query()
                    ->whereNotIn('student_id', Student::withTrashed()->whereIn('institute_id', $excluded)->select('id'))
                    ->count()],
            ];
        });
    }

    /** نسخةٌ جديدة بلا بيانات لا تعرض أصفاراً على واجهتها. */
    public static function worthShowing(): bool
    {
        return collect(self::get())->sum('value') > 0;
    }
}
