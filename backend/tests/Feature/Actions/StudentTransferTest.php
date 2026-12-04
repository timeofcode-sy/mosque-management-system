<?php

namespace Tests\Feature\Actions;

use App\Actions\OpenAttendanceSession;
use App\Actions\TakeAttendance;
use App\Actions\TransferStudent;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentTransfer;
use App\Models\User;
use App\Queries\RosterQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

class StudentTransferTest extends TestCase
{
    use RefreshDatabase;

    private Institute $institute;

    private Course $course;

    private CourseCircle $from;

    private CourseCircle $to;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institute = Institute::factory()->create();
        $this->course = Course::factory()->current()->create(['institute_id' => $this->institute->id]);
        $shift = Shift::factory()->create(['course_id' => $this->course->id]);

        $this->from = CourseCircle::factory()->create(['course_id' => $this->course->id, 'shift_id' => $shift->id]);
        $this->to = CourseCircle::factory()->create(['course_id' => $this->course->id, 'shift_id' => $shift->id]);

        $this->student = Student::factory()->create(['institute_id' => $this->institute->id]);
    }

    public function test_transfer_closes_the_old_enrollment_and_opens_a_new_one(): void
    {
        $old = Enrollment::factory()->create([
            'course_circle_id' => $this->from->id,
            'student_id' => $this->student->id,
        ]);

        $new = app(TransferStudent::class)->handle($this->student, $this->to, 'الانتقال إلى مستوى أعلى');

        $this->assertSame(EnrollmentStatus::Transferred, $old->refresh()->status);
        $this->assertNotNull($old->left_on);

        $this->assertSame(EnrollmentStatus::Active, $new->status);
        $this->assertSame($this->to->id, $new->course_circle_id);
    }

    public function test_a_student_can_be_transferred_back_to_a_circle_he_left(): void
    {
        Enrollment::factory()->create([
            'course_circle_id' => $this->from->id,
            'student_id' => $this->student->id,
            'enrolled_on' => '2026-11-01',
        ]);

        app(TransferStudent::class)->handle($this->student, $this->to, transferredOn: '2026-11-10');
        $back = app(TransferStudent::class)->handle($this->student, $this->from, transferredOn: '2026-12-04');

        $this->assertSame(EnrollmentStatus::Active, $back->status);
        $this->assertSame($this->from->id, $back->course_circle_id);
        $this->assertSame(2, Enrollment::query()->where('course_circle_id', $this->from->id)->where('student_id', $this->student->id)->count());
        $this->assertSame(1, Enrollment::query()->where('student_id', $this->student->id)->where('status', EnrollmentStatus::Active)->count());

        // كشفُ الأيام الماضية يرى مرورَه الأول، وكشفُ اليوم مرورَه الثاني — لا يتكرّر في أيٍّ منهما.
        $roster = app(RosterQuery::class);
        $this->assertCount(1, $roster->enrollmentsOn($this->from, '2026-11-05'));
        $this->assertCount(0, $roster->enrollmentsOn($this->from, '2026-11-20'));
        $this->assertCount(1, $roster->enrollmentsOn($this->from, '2026-12-04'));
    }

    public function test_transfer_is_recorded_in_the_transfers_log(): void
    {
        Enrollment::factory()->create([
            'course_circle_id' => $this->from->id,
            'student_id' => $this->student->id,
        ]);

        $admin = User::factory()->create();

        app(TransferStudent::class)->handle($this->student, $this->to, 'اكتظاظ الحلقة', $admin);

        $transfer = StudentTransfer::query()->where('student_id', $this->student->id)->sole();

        $this->assertSame($this->from->id, $transfer->from_course_circle_id);
        $this->assertSame($this->to->id, $transfer->to_course_circle_id);
        $this->assertSame($this->course->id, $transfer->course_id);
        $this->assertSame('اكتظاظ الحلقة', $transfer->reason);
        $this->assertSame($admin->id, $transfer->performed_by);
    }

    public function test_the_student_disappears_from_the_old_circle_roster_but_keeps_the_attendance_history(): void
    {
        $old = Enrollment::factory()->create([
            'course_circle_id' => $this->from->id,
            'student_id' => $this->student->id,
        ]);

        $session = AttendanceSession::factory()->create([
            'course_circle_id' => $this->from->id,
            'session_date' => Carbon::today()->subDay(),
        ]);

        Attendance::factory()->create([
            'attendance_session_id' => $session->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $old->id,
            'status' => AttendanceStatus::Present,
        ]);

        app(TransferStudent::class)->handle($this->student, $this->to);

        $this->assertSame(0, $this->from->activeEnrollments()->count());
        $this->assertSame(1, $this->to->activeEnrollments()->count());

        $this->assertSame(1, $old->attendances()->count());
        $this->assertSame(1, $this->student->attendances()->count());
    }

    public function test_on_the_transfer_day_the_student_is_on_the_new_roster_only(): void
    {
        Enrollment::factory()->create([
            'course_circle_id' => $this->from->id,
            'student_id' => $this->student->id,
            'enrolled_on' => Carbon::today()->subMonth(),
        ]);

        app(TransferStudent::class)->handle($this->student, $this->to);

        $roster = app(RosterQuery::class);
        $today = Carbon::today()->toDateString();
        $yesterday = Carbon::yesterday()->toDateString();

        $this->assertFalse($roster->enrollmentsOn($this->from, $today)->contains('student_id', $this->student->id));
        $this->assertTrue($roster->enrollmentsOn($this->to, $today)->contains('student_id', $this->student->id));

        // ويومُ أمس يبقى في كشف القديمة: التفقّدُ الرجعي يرى الحلقة كما كانت.
        $this->assertTrue($roster->enrollmentsOn($this->from, $yesterday)->contains('student_id', $this->student->id));
        $this->assertFalse($roster->enrollmentsOn($this->to, $yesterday)->contains('student_id', $this->student->id));
    }

    public function test_the_rows_seeded_in_the_old_circle_from_the_transfer_day_go_and_the_new_open_session_gets_one(): void
    {
        Enrollment::factory()->create([
            'course_circle_id' => $this->from->id,
            'student_id' => $this->student->id,
            'enrolled_on' => Carbon::today()->subMonth(),
        ]);

        $today = Carbon::today()->toDateString();
        $oldSession = app(OpenAttendanceSession::class)->handle($this->from, $today);
        $past = app(OpenAttendanceSession::class)->handle($this->from, Carbon::yesterday()->toDateString());
        $newSession = app(OpenAttendanceSession::class)->handle($this->to, $today);

        $this->assertSame(1, $oldSession->attendances()->count());
        $this->assertSame(0, $newSession->attendances()->count());

        app(TransferStudent::class)->handle($this->student, $this->to);

        $this->assertSame(0, $oldSession->attendances()->count());
        $this->assertSame(1, $oldSession->attendances()->withTrashed()->count());
        $this->assertSame(1, $past->attendances()->count(), 'حضورُ ما قبل النقل يبقى في القديمة.');
        $this->assertSame(1, $newSession->attendances()->where('student_id', $this->student->id)->count());
    }

    public function test_attendance_for_a_student_who_is_not_on_the_roster_that_day_is_ignored(): void
    {
        Enrollment::factory()->create([
            'course_circle_id' => $this->from->id,
            'student_id' => $this->student->id,
            'enrolled_on' => Carbon::today()->subMonth(),
        ]);

        app(TransferStudent::class)->handle($this->student, $this->to);

        // جهازُ أستاذٍ لم يستلم النقلَ بعد يفتح القديمة ويكتب له فيها.
        $session = app(OpenAttendanceSession::class)->handle($this->from, Carbon::today()->toDateString());
        app(TakeAttendance::class)->handle($session, [$this->student->id => ['status' => 'absent']]);

        $this->assertSame(0, $session->attendances()->where('student_id', $this->student->id)->count());
    }

    /**
     * 🔄 1.6.5 — نقلٌ إلى حلقته نفسها لا عمل له (نُقل إليها من جهازٍ آخر أو من اللوحة). كان رفضاً يبقى في طابور الجهاز.
     */
    public function test_transferring_into_the_same_circle_changes_nothing(): void
    {
        $current = Enrollment::factory()->create([
            'course_circle_id' => $this->from->id,
            'student_id' => $this->student->id,
        ]);

        $result = app(TransferStudent::class)->handle($this->student, $this->from);

        $this->assertTrue($result->is($current));
        $this->assertSame(1, Enrollment::query()->where('student_id', $this->student->id)->count());
        $this->assertSame(0, StudentTransfer::query()->count());
    }

    /**
     * 🔄 1.6.5 — بلا تسجيلٍ جارٍ في الدورة: يُسجَّل في الحلقة الجديدة، فهي ما قصده الجهاز.
     */
    public function test_transferring_a_student_with_no_enrollment_in_the_course_enrolls_him(): void
    {
        $enrollment = app(TransferStudent::class)->handle($this->student, $this->to);

        $this->assertSame($this->to->id, $enrollment->course_circle_id);
        $this->assertSame(EnrollmentStatus::Active, $enrollment->status);
    }

    public function test_a_dismissed_student_is_not_transferred(): void
    {
        $this->student->update(['status' => StudentStatus::Dismissed]);

        $this->expectException(RuntimeException::class);

        app(TransferStudent::class)->handle($this->student, $this->to);
    }
}
