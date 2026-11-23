<?php

namespace App\Support;

use App\Enums\PanelRole;
use App\Exceptions\InstituteLimitReached;
use App\Models\Circle;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;

/**
 * ✅ م.11.5 — حدودُ المعهد: كم طالباً وأستاذاً وحلقةً وحسابَ إدارةٍ يُنشئ.
 *
 * الحدُّ في `institutes.limits` (JSON)، و`null` أو غيابُه «بلا حد» — فالمعاهدُ القائمة قبل المرحلة 11 لا تتغيّر.
 * والفحصُ في موضعين: عند إنشاء الصفّ نفسه (مراقبُ Student و Teacher و Circle في AppServiceProvider) فلا يفلت منه
 * طريق — لوحةٌ أو API أو مزامنةٌ أو استيراد — وقبل العمل في الشاشات والاستيراد ليُقال السببُ قبل أن يُكتب شيء.
 *
 * والعدُّ للقائم وحده: المحذوفُ حذفاً ليّناً لا يحجز مكاناً.
 */
class InstituteLimits
{
    public const array KEYS = ['students', 'teachers', 'circles', 'admins'];

    public static function label(string $key): string
    {
        return match ($key) {
            'students' => 'الطلاب',
            'teachers' => 'الأساتذة',
            'circles' => 'الحلقات',
            'admins' => 'حسابات الإدارة',
            default => $key,
        };
    }

    public static function limitOf(Institute $institute, string $key): ?int
    {
        $value = ($institute->limits ?? [])[$key] ?? null;

        return $value === null || $value === '' ? null : max(0, (int) $value);
    }

    /**
     * القائمُ الآن — في الملف المفتوح (per_institute) أو القاعدة الواحدة.
     */
    public static function usage(Institute $institute, string $key): int
    {
        return match ($key) {
            'students' => Student::query()->where('institute_id', $institute->id)->count(),
            'teachers' => Teacher::query()->where('institute_id', $institute->id)->count(),
            'circles' => Circle::query()->where('institute_id', $institute->id)->count(),
            'admins' => self::administrators($institute),
            default => 0,
        };
    }

    /**
     * يرفض إن لم يتّسع الحدُّ لـ[adding] جديداً.
     *
     * @throws InstituteLimitReached
     */
    public static function assertCanAdd(Institute|int|null $institute, string $key, int $adding = 1): void
    {
        $institute = is_int($institute) ? Institute::query()->find($institute) : $institute;

        if ($institute === null || ($limit = self::limitOf($institute, $key)) === null) {
            return;
        }

        $usage = self::usage($institute, $key);

        if ($usage + $adding > $limit) {
            throw new InstituteLimitReached($key, sprintf(
                'بلغ المعهدُ حدَّ %s (%d). تواصل مع فريق نزلاً لرفعه.',
                self::label($key),
                $limit,
            ));
        }
    }

    /**
     * حساباتُ الإدارة داخل المعهد: المديرُ والمشرف — لا الأدوارُ العابرة ولا المولَّدةُ مع سجلّاتها.
     */
    private static function administrators(Institute $institute): int
    {
        $tables = config('permission.table_names');
        $teamKey = config('permission.column_names.team_foreign_key');

        return DB::table($tables['model_has_roles'])
            ->join($tables['roles'], $tables['roles'].'.id', '=', $tables['model_has_roles'].'.role_id')
            ->where($tables['model_has_roles'].'.'.$teamKey, $institute->id)
            ->whereIn($tables['roles'].'.name', [PanelRole::Admin->value, PanelRole::Supervisor->value])
            ->distinct()
            ->count($tables['model_has_roles'].'.model_id');
    }
}
