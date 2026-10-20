<?php

namespace Tests\Feature;

use App\Actions\RecordJuzExam;
use App\Models\AbsenceExcuse;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\ChangeLog;
use App\Models\Enrollment;
use App\Models\JuzExam;
use App\Models\MemorizationLog;
use App\Models\PersonalTrait;
use App\Models\Student;
use App\Models\StudentPoint;
use App\Models\TeacherAttendance;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * محوُ نشاط التجربة قبل الإطلاق: يذهب النشاطُ ويبقى الطلابُ والحلقات، وتصل الأجهزةَ عمليّاتُ الحذف.
 */
class PurgeActivityCommandTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    public function test_activity_is_wiped_while_students_and_circles_stay_and_devices_learn_of_it(): void
    {
        $this->buildInstitute();
        $courseCircle = $this->makeCourseCircle();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $enrollment = Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);
        $session = AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id]);
        $attendance = Attendance::factory()->create([
            'attendance_session_id' => $session->id,
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'note' => 'ملاحظة تجربة',
        ]);
        TeacherAttendance::factory()->create(['attendance_session_id' => $session->id]);
        StudentPoint::factory()->create(['student_id' => $student->id, 'course_circle_id' => $courseCircle->id]);
        MemorizationLog::factory()->create(['student_id' => $student->id, 'course_circle_id' => $courseCircle->id]);
        AbsenceExcuse::factory()->approved()->create(['student_id' => $student->id]);
        Announcement::query()->create(['institute_id' => $this->institute->id, 'scope' => 'institute', 'title' => 'إعلان تجربة', 'body' => 'نص', 'published_at' => now()]);
        $student->personalTraits()->attach(PersonalTrait::factory()->create()->id, ['uuid' => (string) Str::uuid()]);

        $this->artisan('mousqe:purge-activity', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, AttendanceSession::withTrashed()->count());
        $this->assertSame(0, Attendance::withTrashed()->count());
        $this->assertSame(0, TeacherAttendance::withTrashed()->count());
        $this->assertSame(0, StudentPoint::withTrashed()->count());
        $this->assertSame(0, MemorizationLog::withTrashed()->count());
        $this->assertSame(0, AbsenceExcuse::withTrashed()->count());
        $this->assertSame(0, Announcement::withTrashed()->count());
        $this->assertSame(0, $student->personalTraits()->count());

        $this->assertNotNull($student->fresh());
        $this->assertNotNull($courseCircle->fresh());

        $this->assertTrue(ChangeLog::query()->where('row_uuid', $attendance->uuid)->where('operation', 'delete')->exists());
        $this->assertTrue(ChangeLog::query()->where('row_uuid', $session->uuid)->where('operation', 'delete')->exists());
    }

    public function test_a_trial_sabr_leaves_no_memorized_juz_behind(): void
    {
        $this->seed(CurriculumSeeder::class);
        $this->buildInstitute();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        app(RecordJuzExam::class)->handle($student, 2, 87);
        $this->assertSame(1, $student->curriculumProgress()->count());

        $this->artisan('mousqe:purge-activity', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, $student->curriculumProgress()->count());
        $this->assertSame(0, JuzExam::withTrashed()->count());
    }
}
