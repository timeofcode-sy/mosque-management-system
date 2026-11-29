<?php

namespace App\Console\Commands;

use App\Actions\EndEnrollment;
use App\Concerns\RunsInInstituteFiles;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\Student;
use Illuminate\Console\Command;

/**
 * 🔄 1.5.0 — تسجيلاتٌ بقيت جاريةً لمن خرج من الحلقة.
 *
 * قبل EndEnrollment كان حذفُ الطالب وتغييرُ حالته إلى منسحبٍ أو مفصول لا يمسّان تسجيلَه، فبقي يُعدّ في حلقته
 * ويظهر في كشفها. وتسجيلٌ أُنهي بلا تاريخ (`left_on` فارغ وحالتُه غيرُ «مسجَّل») يُكمَل تاريخُه. يُشغَّل كلَّ ليلة،
 * وتكرارُه لا يغيّر شيئاً: ما أُصلح لا يعود يطابق الشرط. وكلُّ إصلاحٍ يمرّ بالنموذج فيصل الأجهزةَ بالسحب.
 */
class RepairEnrollmentsCommand extends Command
{
    use RunsInInstituteFiles;

    protected $signature = 'enrollments:repair';

    protected $description = 'ينهي تسجيلات الطلاب المحذوفين وغير النشطين، ويكمل تاريخ ما أُنهي بلا تاريخ';

    public function handle(EndEnrollment $endEnrollment): int
    {
        return $this->inEachInstituteFile(function (?Institute $institute) use ($endEnrollment): int {
            $leaving = Student::withTrashed()
                ->where(fn ($query) => $query->whereNotNull('deleted_at')->orWhere('status', '!=', StudentStatus::Active))
                ->select('id');

            $repaired = 0;

            Enrollment::query()
                ->where(fn ($query) => $query
                    ->where(fn ($active) => $active->where('status', EnrollmentStatus::Active)->whereIn('student_id', $leaving))
                    ->orWhere(fn ($ended) => $ended->where('status', '!=', EnrollmentStatus::Active)->whereNull('left_on')))
                ->get()
                ->each(function (Enrollment $enrollment) use ($endEnrollment, &$repaired): void {
                    $status = $enrollment->status === EnrollmentStatus::Active ? EnrollmentStatus::Left : $enrollment->status;
                    $endEnrollment->handle($enrollment, $status);
                    $repaired++;
                });

            $this->line(($institute === null ? '' : "{$institute->name}: ")."أُصلح {$repaired} تسجيلاً");

            return self::SUCCESS;
        });
    }
}
