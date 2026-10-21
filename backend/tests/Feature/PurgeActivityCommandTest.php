<?php

namespace Tests\Feature;

use App\Actions\ImportInstitute;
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
use App\Models\SyncDevice;
use App\Models\TeacherAttendance;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    /**
     * الإطلاقُ عند مغرب 2026-10-20 (17:58 بمواقيت النظام): ما قبله تجربةٌ تُمحى، وما بعده يبقى —
     * ولو كان من اليوم نفسه، ولا يُمسّ حفظُ الطالب السابقُ الذي كتبه الاستيراد بتاريخٍ قديم.
     */
    public function test_only_activity_before_the_launch_sunset_is_wiped(): void
    {
        $this->buildInstitute();
        $morning = $this->makeCourseCircle();
        $evening = $this->makeCourseCircle();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $enrollment = Enrollment::factory()->create(['course_circle_id' => $morning->id, 'student_id' => $student->id]);

        $at = fn (string $moment) => Carbon::parse($moment, config('app.timezone'));
        $session = fn (string $date, string $created, $circle = null) => AttendanceSession::factory()->create([
            'course_circle_id' => ($circle ?? $morning)->id, 'session_date' => $date, 'created_at' => $at($created),
        ]);

        // يومُ الإطلاق: حلقةُ الصباح تجربة، وحلقةُ ما بعد المغرب أوّلُ دوامٍ حقيقي.
        $trial = $session('2026-10-18', '2026-10-18 09:00');
        $launchMorning = $session('2026-10-20', '2026-10-20 10:00');
        $launchEvening = $session('2026-10-20', '2026-10-20 18:20', $evening);
        $after = $session('2026-10-21', '2026-10-21 18:20');

        foreach ([$trial, $launchMorning, $launchEvening, $after] as $s) {
            Attendance::factory()->create(['attendance_session_id' => $s->id, 'student_id' => $student->id, 'enrollment_id' => $enrollment->id]);
            StudentPoint::factory()->create(['student_id' => $student->id, 'attendance_session_id' => $s->id, 'awarded_on' => $s->session_date, 'created_at' => $s->created_at]);
        }

        $trialRecitation = MemorizationLog::factory()->create(['student_id' => $student->id, 'date' => '2026-10-19', 'created_at' => $at('2026-10-19 10:00')]);
        $realRecitation = MemorizationLog::factory()->create(['student_id' => $student->id, 'date' => '2026-10-20', 'created_at' => $at('2026-10-20 19:00')]);
        $prior = MemorizationLog::factory()->create([
            'student_id' => $student->id, 'date' => '2026-09-30', 'created_at' => $at('2026-10-14 02:00'),
            'notes' => ImportInstitute::PRIOR_MEMORIZATION_NOTE,
        ]);
        $trialExcuse = AbsenceExcuse::factory()->create(['student_id' => $student->id, 'created_at' => $at('2026-10-17 12:00')]);
        $realExcuse = AbsenceExcuse::factory()->create(['student_id' => $student->id, 'created_at' => $at('2026-10-21 08:00')]);
        $announcement = Announcement::query()->create(['institute_id' => $this->institute->id, 'scope' => 'institute', 'title' => 'ترحيب', 'body' => 'نص', 'published_at' => $at('2026-10-15 10:00')]);
        $staleDevice = SyncDevice::query()->create(['device_uuid' => (string) Str::uuid(), 'user_id' => $this->admin->id, 'app' => 'teacher', 'last_pulled_at' => $at('2026-10-19 10:00')]);
        $liveDevice = SyncDevice::query()->create(['device_uuid' => (string) Str::uuid(), 'user_id' => $this->admin->id, 'app' => 'teacher', 'last_pulled_at' => $at('2026-10-21 10:00')]);
        SyncDevice::query()->whereKey($staleDevice->id)->update(['updated_at' => $at('2026-10-19 10:00')]);

        $this->artisan('mousqe:purge-activity', ['--before' => '2026-10-20', '--sunset' => true, '--force' => true])
            ->expectsOutputToContain('2026-10-20 17:58')
            ->assertSuccessful();

        $this->assertEqualsCanonicalizing(
            [$launchEvening->id, $after->id],
            AttendanceSession::withTrashed()->pluck('id')->all(),
        );
        $this->assertSame(2, Attendance::withTrashed()->count());
        $this->assertSame(2, StudentPoint::withTrashed()->count());
        $this->assertNull(MemorizationLog::withTrashed()->find($trialRecitation->id));
        $this->assertNotNull(MemorizationLog::find($realRecitation->id));
        $this->assertNotNull(MemorizationLog::find($prior->id));
        $this->assertNull(AbsenceExcuse::withTrashed()->find($trialExcuse->id));
        $this->assertNotNull(AbsenceExcuse::find($realExcuse->id));
        $this->assertNotNull(Announcement::find($announcement->id));
        $this->assertNull(SyncDevice::find($staleDevice->id));
        $this->assertNotNull(SyncDevice::find($liveDevice->id));
        $this->assertTrue(ChangeLog::query()->where('row_uuid', $trial->uuid)->where('operation', 'delete')->exists());
    }

    public function test_a_dry_run_counts_and_wipes_nothing(): void
    {
        $this->buildInstitute();
        AttendanceSession::factory()->create(['course_circle_id' => $this->makeCourseCircle()->id, 'session_date' => '2026-10-18']);

        $this->artisan('mousqe:purge-activity', ['--before' => '2026-10-20', '--dry-run' => true])->assertSuccessful();

        $this->assertSame(1, AttendanceSession::count());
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
