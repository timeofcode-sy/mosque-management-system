<?php

namespace App\Actions;

use App\Models\Circle;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\GuardianStudent;
use App\Models\Shift;
use App\Models\ShiftDay;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ApiScope;
use App\Support\InstituteRows;
use App\Support\SyncSequence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * 🔄 1.5.0 — صورةُ جدولٍ كاملة كما هو الآن على الخادم، يطابق بها الجهازُ ما عنده.
 *
 * السحبُ تيّارُ تغييرات: ما فات الجهازَ منه لا يعود إليه أبداً. وقد وُجدت أجهزةٌ بقي فيها طالبٌ حُذف، وتسجيلٌ
 * أُغلق بنقلٍ ما زال مفتوحاً، فبقي الطالبُ في كشف حلقته القديمة والعدّادُ يقول غير ذلك. وأيُّ حذفٍ جماعيٍّ
 * لا يمرّ بأحداث Eloquent (أيامُ الدوام مثلاً) يترك الأثرَ نفسه.
 *
 * فيطلب الجهازُ صورةَ جداول الكشف (الحلقاتُ والطلابُ وتسجيلاتُهم ودواماتُها) مرّةً في اليوم بعد السحب:
 * يكتب كلَّ صفٍّ فيها بحمولته كما يكتبه السحب، ويحذف ما عنده ممّا ليس فيها. والصفوفُ صفوفُ المعهد وحده
 * بشرط InstituteRows نفسِه الذي يُبنى عليه ملفُّ المعهد.
 */
class SyncSnapshot
{
    /**
     * الجداولُ التي تُطلب صورتُها: ما يبني كشفَ الحلقة وعدّاداتها. وكلُّها صفوفٌ يكتبها الخادم وحده،
     * فلا يحذف الجهازُ بمطابقتها شيئاً كتبه هو ولم يصل بعد.
     *
     * @var array<string, class-string<Model>>
     */
    public const array TABLES = [
        'courses' => Course::class,
        'circles' => Circle::class,
        'shifts' => Shift::class,
        'shift_days' => ShiftDay::class,
        'course_circles' => CourseCircle::class,
        'teachers' => Teacher::class,
        'course_circle_teachers' => CourseCircleTeacher::class,
        'students' => Student::class,
        'enrollments' => Enrollment::class,
        'guardian_student' => GuardianStudent::class,
    ];

    /** ما يُحجب عن جهاز من لا يدير الطلاب — نظيرُ SyncPull::MANAGERS_ONLY. */
    private const array MANAGERS_ONLY = [
        'students' => ['national_id'],
    ];

    /**
     * @return array{table: string, server_seq: int, rows: list<array<string, mixed>>}
     */
    public function handle(User $user, string $table): array
    {
        $institute = ApiScope::for($user)->institute();
        $model = self::TABLES[$table];

        // العدّادُ قبل القراءة: ما كُتب بعدها يصل الجهازَ بالسحب التالي، فلا يضيع بين الاثنين.
        $serverSeq = SyncSequence::current('institute:'.$institute->uuid);

        $hidden = $user->can('students.manage') ? [] : (self::MANAGERS_ONLY[$table] ?? []);

        $rows = $model::query()
            ->whereRaw(InstituteRows::conditions($institute)[$table])
            ->orderBy('id')
            ->get()
            ->map(fn (Model $row): array => Arr::except($row->toArray(), $hidden))
            ->values()
            ->all();

        return ['table' => $table, 'server_seq' => $serverSeq, 'rows' => $rows];
    }
}
