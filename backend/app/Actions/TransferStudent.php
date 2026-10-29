<?php

namespace App\Actions;

use App\Enums\EnrollmentStatus;
use App\Enums\SessionStatus;
use App\Models\Attendance;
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
    public function __construct(private readonly OpenAttendanceSession $openSession) {}

    public function handle(
        Student $student,
        CourseCircle $to,
        ?string $reason = null,
        ?User $performedBy = null,
        ?string $transferredOn = null,
    ): Enrollment {
        $from = $this->activeEnrollmentInCourse($student, $to);

        if ($from->course_circle_id === $to->id) {
            throw new RuntimeException('الطالب مسجَّل في هذه الحلقة أصلاً.');
        }

        $date = Carbon::parse($transferredOn ?? Carbon::today()->toDateString())->toDateString();

        return DB::transaction(function () use ($student, $from, $to, $reason, $performedBy, $date): Enrollment {
            $from->update([
                'status' => EnrollmentStatus::Transferred,
                'left_on' => Carbon::parse($date)->subDay()->toDateString(),
            ]);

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

            $this->leaveOldSessions($student, $from->course_circle_id, $date);
            $this->joinOpenSessions($to, $date, $performedBy);

            return $enrollment;
        });
    }

    /**
     * صفوفُ الطالب في جلسات الحلقة القديمة من يوم النقل فصاعداً — غير المقفلة.
     */
    private function leaveOldSessions(Student $student, int $courseCircleId, string $date): void
    {
        Attendance::query()
            ->where('student_id', $student->id)
            ->whereHas('attendanceSession', fn ($query) => $query
                ->where('course_circle_id', $courseCircleId)
                ->whereDate('session_date', '>=', $date)
                ->where('status', '!=', SessionStatus::Locked))
            ->get()
            ->each(fn (Attendance $attendance) => $attendance->delete());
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

    private function activeEnrollmentInCourse(Student $student, CourseCircle $to): Enrollment
    {
        $enrollment = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active)
            ->whereHas('courseCircle', fn ($query) => $query->where('course_id', $to->course_id))
            ->first();

        if ($enrollment === null) {
            throw new RuntimeException('لا يوجد تسجيل جارٍ للطالب في هذه الدورة.');
        }

        return $enrollment;
    }
}
