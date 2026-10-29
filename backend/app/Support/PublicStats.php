<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\CourseCircle;
use App\Models\Institute;
use App\Models\Student;
use Illuminate\Support\Facades\Cache;

/**
 * أرقامُ «نزلاً» على الرئيسية: أعدادٌ مجمّعة من النظام كلّه، بلا اسمٍ ولا معهدٍ بعينه.
 *
 * تُحفظ ساعةً كي لا يعدّ كلُّ زائرٍ الجداولَ من جديد. والمحذوفُ لا يُعدّ (SoftDeletes).
 */
final class PublicStats
{
    public const CACHE_KEY = 'public-stats';

    /**
     * @return array<int, array{key: string, label: string, value: int}>
     */
    public static function get(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), fn (): array => [
            ['key' => 'institutes', 'label' => 'المعاهد والمساجد', 'value' => Institute::query()->where('is_active', true)->count()],
            ['key' => 'circles', 'label' => 'الحلقات', 'value' => CourseCircle::query()->count()],
            ['key' => 'students', 'label' => 'الطلاب والطالبات', 'value' => Student::query()->count()],
            ['key' => 'attendances', 'label' => 'سجلّات الحضور', 'value' => Attendance::query()->count()],
        ]);
    }

    /** نسخةٌ جديدة بلا بيانات لا تعرض أصفاراً على واجهتها. */
    public static function worthShowing(): bool
    {
        return collect(self::get())->sum('value') > 0;
    }
}
