<?php

namespace App\Actions;

use App\Enums\EnrollmentStatus;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Models\AttendanceSession;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentTransfer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * نقل طالب بين حلقتين ضمن الدورة نفسها.
 *
 * التسجيل القديم يُغلق بحالة "منقول" ولا يُحذف، فيبقى سجل الحضور المرتبط به قابلاً
 * للاستعلام بينما يختفي الطالب من تفقّد الحلقة القديمة.
 *
 * 🔄 1.1.0: القديمُ يُغلق بـ**اليوم السابق** للنقل والجديدُ يبدأ يومَه — `left_on` آخرُ يومٍ في الحلقة
 * (RosterQuery). كانا يُغلقان ويبدآن في اليوم نفسه، فكان الطالبُ في كشف الحلقتين يومَ نقله. وما زُرع له
 * في جلسات القديمة من يوم النقل فصاعداً يُحذف حذفاً ليّناً (يصل الأجهزةَ حذفاً)، وجلساتُ الجديدة المفتوحة
 * مسودّةً تُزرع له. والجلسةُ المقفلة لا تُمسّ في الحالين.
 */
class TransferStudent
{
    public function __construct(
        private readonly OpenAttendanceSession $openSession,
        private readonly EndEnrollment $endEnrollment,
        private readonly EnrollStudent $enrollStudent,
    ) {}

    public function handle(
        Student $student,
        CourseCircle $to,
        ?string $reason = null,
        ?User $performedBy = null,
        ?string $transferredOn = null,
    ): Enrollment {
        $from = $this->activeEnrollmentInCourse($student, $to);
        $date = Carbon::parse($transferredOn ?? Carbon::today()->toDateString())->toDateString();

        // 🔄 1.6.5 — ما يقصده الجهازُ أن يكون الطالبُ في الحلقة الجديدة. فإن كان فيها أصلاً (نُقل من جهازٍ آخر أو
        // من اللوحة) فلا عمل، وإن لم يكن له تسجيلٌ جارٍ في الدورة (أُخرج منها قبل وصول النقل) سُجِّل فيها. كانت
        // الحالتان رفضاً يبقى معزولاً في طابور الجهاز. والمنسحبُ والمفصول لا يُعادان إلى حلقة.
        if ($from?->course_circle_id === $to->id) {
            return $from;
        }

        if ($from === null) {
            if ($student->status !== StudentStatus::Active) {
                throw new RuntimeException('الطالب '.$student->status->label().'، فلا يُنقل إلى حلقة.');
            }

            return DB::transaction(function () use ($student, $to, $date, $performedBy): Enrollment {
                $enrollment = $this->enrollStudent->handle($student, $to, $date);
                $this->joinOpenSessions($to, $date, $performedBy);

                return $enrollment;
            });
        }

        return DB::transaction(function () use ($student, $from, $to, $reason, $performedBy, $date): Enrollment {
            $this->endEnrollment->handle($from, EnrollmentStatus::Transferred, $date);

            $enrollment = Enrollment::create([
                'course_circle_id' => $to->id,
                'student_id' => $student->id,
                'status' => EnrollmentStatus::Active,
                'enrolled_on' => $date,
            ]);

            StudentTransfer::create([
                'student_id' => $student->id,
                'course_id' => $to->course_id,
                'from_course_circle_id' => $from->course_circle_id,
                'to_course_circle_id' => $to->id,
                'transferred_on' => $date,
                'reason' => $reason,
                'performed_by' => $performedBy?->id,
            ]);

            $this->joinOpenSessions($to, $date, $performedBy);

            return $enrollment;
        });
    }

    /**
     * جلساتُ الحلقة الجديدة المفتوحة مسودّةً من يوم النقل: تُزرع له كما يُزرع لطلابها عند الفتح.
     */
    private function joinOpenSessions(CourseCircle $to, string $date, ?User $performedBy): void
    {
        AttendanceSession::query()
            ->where('course_circle_id', $to->id)
            ->whereDate('session_date', '>=', $date)
            ->where('status', SessionStatus::Draft)
            ->get()
            ->each(fn (AttendanceSession $session) => $this->openSession->handle(
                $to,
                $session->session_date->toDateString(),
                $performedBy,
            ));
    }

    private function activeEnrollmentInCourse(Student $student, CourseCircle $to): ?Enrollment
    {
        return Enrollment::query()
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active)
            ->whereHas('courseCircle', fn ($query) => $query->where('course_id', $to->course_id))
            ->first();
    }
}
