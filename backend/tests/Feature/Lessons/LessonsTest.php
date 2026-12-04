<?php

namespace Tests\Feature\Lessons;

use App\Actions\CompleteLessonSession;
use App\Actions\OpenLessonSession;
use App\Actions\SaveLesson;
use App\Actions\TakeLessonAttendance;
use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\ExcuseStatus;
use App\Enums\GuardianRelation;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Models\AbsenceExcuse;
use App\Models\ChangeLog;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use App\Models\GuardianStudent;
use App\Models\Lesson;
use App\Models\LessonAttendance;
use App\Models\LessonCategory;
use App\Models\LessonSession;
use App\Models\Student;
use App\Models\User;
use App\Queries\LessonAudienceQuery;
use App\Queries\StudentPointsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.12.1 — الدروسُ الجماعية على الخادم: الجمهور، والتسجيلُ من المزامنة بصلاحيته، والإنهاء، والتأخّر، والنقاط،
 * وREST برنامج الإدارة، وسجلُّ الطالب ووليّ أمره.
 */
class LessonsTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private CourseCircle $first;

    private CourseCircle $second;

    /** @var array<string, Student> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->first = $this->makeCourseCircle('حلقة أبي بكر');
        $this->second = $this->makeCourseCircle('حلقة عمر');

        foreach (['ali' => $this->first, 'omar' => $this->first, 'zaid' => $this->second] as $key => $courseCircle) {
            $this->students[$key] = Student::factory()->create(['institute_id' => $this->institute->id]);
            Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $this->students[$key]->id]);
        }
    }

    public function test_a_lesson_is_saved_with_its_circles_and_a_weekly_schedule(): void
    {
        $lesson = app(SaveLesson::class)->handle($this->institute, [
            'title' => 'مجلس التفسير', 'audience' => 'circles', 'circle_ids' => [$this->first->circle_id],
            'schedule' => 'weekly', 'weekdays' => [5], 'starts_on' => '2026-11-01', 'ends_on' => '2026-12-31',
            'start_time' => '17:00',
        ]);

        $this->assertSame([$this->first->circle_id], $lesson->lessonCircles()->pluck('circle_id')->all());
        $this->assertTrue($lesson->occursOn('2026-11-06'), 'الجمعة');
        $this->assertFalse($lesson->occursOn('2026-11-07'));
        $this->assertFalse($lesson->occursOn('2027-01-01'), 'بعد نهايته');
        $this->assertSame(['2026-11-06', '2026-11-13'], $lesson->occurrencesBetween('2026-11-01', '2026-11-14'));

        app(SaveLesson::class)->handle($this->institute, [
            'title' => 'مجلس التفسير', 'audience' => 'circles', 'circle_ids' => [$this->second->circle_id],
            'schedule' => 'once', 'weekdays' => [5], 'starts_on' => '2026-11-08',
        ], $lesson);

        $lesson->refresh();
        $this->assertSame([$this->second->circle_id], $lesson->lessonCircles()->pluck('circle_id')->all());
        $this->assertNull($lesson->weekdays, 'الدرسُ لمرة واحدة لا أيامَ له');
        $this->assertTrue(ChangeLog::query()->where('table_name', 'lesson_circles')->where('operation', 'delete')->exists(), 'الحلقةُ المنزوعة تصل الأجهزةَ حذفاً');
    }

    public function test_the_audience_is_the_lessons_circles_or_the_whole_institute(): void
    {
        $today = Carbon::today()->toDateString();
        $forCircle = Lesson::factory()->forCircles()->create(['institute_id' => $this->institute->id]);
        $forCircle->lessonCircles()->create(['circle_id' => $this->first->circle_id]);
        $forAll = Lesson::factory()->create(['institute_id' => $this->institute->id]);

        $audience = app(LessonAudienceQuery::class);

        $this->assertEqualsCanonicalizing(
            [$this->students['ali']->id, $this->students['omar']->id],
            $audience->studentIds($forCircle, $today),
        );
        $this->assertCount(3, $audience->studentIds($forAll, $today));
    }

    public function test_a_whole_institute_lesson_includes_students_without_a_circle_unless_switched_off(): void
    {
        $date = '2026-12-01';
        $lesson = Lesson::factory()->create(['institute_id' => $this->institute->id, 'start_time' => null]);

        $unassigned = Student::factory()->create(['institute_id' => $this->institute->id, 'registration_date' => '2026-11-20']);
        // لا يُعدّ: موقوفٌ، ومسجَّلٌ في المعهد بعد الموعد، وفي معهدٍ آخر.
        Student::factory()->create(['institute_id' => $this->institute->id, 'status' => StudentStatus::Dismissed, 'registration_date' => '2026-11-20']);
        Student::factory()->create(['institute_id' => $this->institute->id, 'registration_date' => '2026-12-05']);
        Student::factory()->create(['registration_date' => '2026-11-20']);

        $audience = app(LessonAudienceQuery::class);
        $everyone = [...array_values(array_map(fn (Student $student) => $student->id, $this->students)), $unassigned->id];

        $this->assertEqualsCanonicalizing($everyone, $audience->studentIds($lesson, $date));
        $this->assertNull($audience->on($lesson, $date)[$unassigned->id]['circle']);

        // «إنهاء الدرس» يكتب من لا حلقةَ له غائباً كغيره.
        $session = app(OpenLessonSession::class)->handle($lesson, $date);
        app(TakeLessonAttendance::class)->handle($session, [$this->students['ali']->id => ['status' => 'present']]);
        app(CompleteLessonSession::class)->handle($session);
        $this->assertSame(AttendanceStatus::Absent, $session->attendances()->where('student_id', $unassigned->id)->sole()->status);
        $this->assertSame(count($everyone), $session->attendances()->count());

        $lesson->update(['include_unassigned' => false]);
        $this->assertEqualsCanonicalizing(
            array_values(array_map(fn (Student $student) => $student->id, $this->students)),
            $audience->studentIds($lesson->refresh(), $date),
        );
    }

    public function test_a_lesson_for_chosen_circles_never_includes_students_without_a_circle(): void
    {
        $lesson = Lesson::factory()->forCircles()->create(['institute_id' => $this->institute->id, 'include_unassigned' => true]);
        $lesson->lessonCircles()->create(['circle_id' => $this->first->circle_id]);
        Student::factory()->create(['institute_id' => $this->institute->id, 'registration_date' => '2026-11-20']);

        $this->assertEqualsCanonicalizing(
            [$this->students['ali']->id, $this->students['omar']->id],
            app(LessonAudienceQuery::class)->studentIds($lesson, '2026-12-01'),
        );
    }

    public function test_the_switch_is_saved_and_defaults_to_on(): void
    {
        $attributes = ['title' => 'مجلس الفجر', 'audience' => 'institute', 'schedule' => 'once', 'starts_on' => '2026-12-01'];

        $lesson = app(SaveLesson::class)->handle($this->institute, $attributes);
        $this->assertTrue($lesson->include_unassigned);

        $lesson = app(SaveLesson::class)->handle($this->institute, [...$attributes, 'include_unassigned' => false], $lesson);
        $this->assertFalse($lesson->include_unassigned);

        // حفظٌ لا يذكره (برنامجُ إدارةٍ أقدم) يُبقي ما اختير.
        $lesson = app(SaveLesson::class)->handle($this->institute, $attributes, $lesson);
        $this->assertFalse($lesson->include_unassigned);
    }

    public function test_a_permitted_teacher_records_any_student_offline_and_completion_marks_the_rest(): void
    {
        $lesson = Lesson::factory()->forCircles()->create(['institute_id' => $this->institute->id, 'start_time' => null]);
        $lesson->lessonCircles()->create(['circle_id' => $this->first->circle_id]);
        $teacher = $this->actingAsTeacher($this->institute);
        $teacher->update(['can_take_lesson_attendance' => true]);

        $today = Carbon::today()->toDateString();
        $sessionUuid = (string) Str::uuid7();

        // عذرٌ مقبول يغطّي اليوم: من لم يحضر بعذرٍ يُكتب معذوراً عند الإنهاء.
        AbsenceExcuse::factory()->create([
            'student_id' => $this->students['omar']->id, 'from_date' => $today, 'to_date' => $today, 'status' => ExcuseStatus::Approved,
        ]);

        $response = $this->postJson('/api/v1/sync/push', ['operations' => [
            ['op_uuid' => (string) Str::uuid7(), 'type' => 'lesson.session.open', 'uuid' => $sessionUuid, 'lesson_uuid' => $lesson->uuid, 'session_date' => $today],
            ['op_uuid' => (string) Str::uuid7(), 'type' => 'lesson.attendance.take', 'session_uuid' => $sessionUuid, 'lesson_uuid' => $lesson->uuid, 'session_date' => $today, 'attendances' => [
                ['student_uuid' => $this->students['ali']->uuid, 'status' => 'present', 'method' => 'scan'],
                // طالبٌ من حلقةٍ ليست في جمهور الدرس ولا في حلقات الأستاذ: يحضر ضيفاً.
                ['student_uuid' => $this->students['zaid']->uuid, 'status' => 'present', 'method' => 'search'],
            ]],
            ['op_uuid' => (string) Str::uuid7(), 'type' => 'lesson.session.complete', 'session_uuid' => $sessionUuid, 'lesson_uuid' => $lesson->uuid, 'session_date' => $today],
        ]]);

        $response->assertOk()->assertJsonCount(3, 'applied')->assertJsonCount(0, 'conflicts');

        $session = LessonSession::query()->where('uuid', $sessionUuid)->sole();
        $this->assertSame(SessionStatus::Completed, $session->status);

        $statuses = $session->attendances()->pluck('status', 'student_id');
        $this->assertSame(AttendanceStatus::Present, $statuses[$this->students['ali']->id]);
        $this->assertSame(AttendanceStatus::Present, $statuses[$this->students['zaid']->id]);
        $this->assertSame(AttendanceStatus::Excused, $statuses[$this->students['omar']->id]);
        $this->assertSame(AttendanceMethod::Scan, $session->attendances()->where('student_id', $this->students['ali']->id)->sole()->method);
    }

    public function test_a_teacher_without_the_switch_is_refused_in_failed(): void
    {
        $lesson = Lesson::factory()->create(['institute_id' => $this->institute->id]);
        $this->actingAsTeacher($this->institute);

        $this->postJson('/api/v1/sync/push', ['operations' => [
            ['op_uuid' => (string) Str::uuid7(), 'type' => 'lesson.session.open', 'lesson_uuid' => $lesson->uuid, 'session_date' => Carbon::today()->toDateString()],
        ]])->assertOk()->assertJsonCount(1, 'conflicts');

        $this->assertSame(0, LessonSession::query()->count());
    }

    public function test_a_disabled_feature_refuses_the_supervisor_too(): void
    {
        $lesson = Lesson::factory()->create(['institute_id' => $this->institute->id]);
        $this->institute->forceFill(['features' => ['lessons' => false]])->save();
        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->postJson('/api/v1/sync/push', ['operations' => [
            ['op_uuid' => (string) Str::uuid7(), 'type' => 'lesson.session.open', 'lesson_uuid' => $lesson->uuid, 'session_date' => Carbon::today()->toDateString()],
        ]])->assertOk()->assertJsonCount(1, 'conflicts');

        $this->getJson('/api/v1/bootstrap')->assertOk()->assertJsonPath('institute.lessons.enabled', false);
    }

    public function test_late_minutes_count_from_the_lesson_start_after_the_grace(): void
    {
        $this->institute->forceFill(['settings' => ['attendance' => ['late_grace_minutes' => 5]]])->save();
        $lesson = Lesson::factory()->create(['institute_id' => $this->institute->id, 'start_time' => '17:00']);
        $session = app(OpenLessonSession::class)->handle($lesson, '2026-11-20');

        app(TakeLessonAttendance::class)->handle($session, [
            $this->students['ali']->id => ['status' => 'late', 'recorded_at' => '2026-11-20 17:20:00'],
            // تسجيلٌ رجعيٌّ في يومٍ آخر: لا مرجعَ للدقائق.
            $this->students['omar']->id => ['status' => 'late', 'recorded_at' => '2026-11-22 09:00:00'],
        ]);

        $minutes = $session->attendances()->pluck('late_minutes', 'student_id');
        $this->assertSame(15, $minutes[$this->students['ali']->id]);
        $this->assertSame(0, $minutes[$this->students['omar']->id]);
    }

    public function test_a_locked_session_refuses_writes_and_a_completed_one_accepts_corrections(): void
    {
        $lesson = Lesson::factory()->create(['institute_id' => $this->institute->id]);
        $session = app(OpenLessonSession::class)->handle($lesson);
        app(CompleteLessonSession::class)->handle($session);

        $this->assertSame(AttendanceStatus::Absent, $session->attendances()->where('student_id', $this->students['ali']->id)->value('status'));

        app(TakeLessonAttendance::class)->handle($session->refresh(), [$this->students['ali']->id => ['status' => 'present']]);
        $this->assertSame(AttendanceStatus::Present, $session->attendances()->where('student_id', $this->students['ali']->id)->value('status'));

        $session->update(['status' => SessionStatus::Locked]);
        $this->expectExceptionMessage('مقفل');
        app(TakeLessonAttendance::class)->handle($session->refresh(), [$this->students['ali']->id => ['status' => 'absent']]);
    }

    public function test_lesson_points_join_the_students_total(): void
    {
        $this->institute->forceFill(['settings' => ['lessons' => ['points' => ['present' => 3, 'late' => 1, 'excused' => 0, 'absent' => 0]]]])->save();
        $regular = Lesson::factory()->create(['institute_id' => $this->institute->id, 'starts_on' => '2026-11-10']);
        $special = Lesson::factory()->create(['institute_id' => $this->institute->id, 'starts_on' => '2026-11-11', 'points' => ['present' => 10]]);

        foreach ([$regular, $special] as $lesson) {
            $session = LessonSession::factory()->create(['lesson_id' => $lesson->id, 'session_date' => $lesson->starts_on]);
            LessonAttendance::factory()->create(['lesson_session_id' => $session->id, 'student_id' => $this->students['ali']->id]);
        }

        $totals = app(StudentPointsQuery::class)->forStudent($this->students['ali']->refresh(), '2026-11-01', '2026-11-30');

        $this->assertSame(13.0, $totals['lessons']);
        $this->assertSame(13.0, $totals['total']);
    }

    public function test_the_admin_manages_lessons_over_rest_and_a_teacher_cannot(): void
    {
        $this->actingAsAdministrator($this->institute);

        $category = $this->postJson('/api/v1/admin/lessons/categories', ['name' => 'سلسلة السيرة', 'color' => '#1F5F5B'])
            ->assertCreated()->json('data');

        $lesson = $this->postJson('/api/v1/admin/lessons', [
            'title' => 'غزوة بدر', 'category_uuid' => $category['uuid'], 'audience' => 'circles',
            'circle_uuids' => [$this->first->circle->uuid], 'schedule' => 'once', 'starts_on' => '2026-12-05',
            'start_time' => '17:30', 'points' => ['present' => 5],
        ])->assertCreated()->json('data');

        $this->assertSame([$this->first->circle->uuid], $lesson['circle_uuids']);
        $this->assertSame('سلسلة السيرة', $lesson['category_name']);

        $this->postJson('/api/v1/admin/lessons', [
            'title' => 'درس', 'audience' => 'circles', 'circle_uuids' => [(string) Str::uuid7()], 'schedule' => 'once', 'starts_on' => '2026-12-05',
        ])->assertUnprocessable();

        $this->putJson('/api/v1/admin/lessons/settings', ['points' => ['present' => 4, 'late' => 2, 'excused' => 1, 'absent' => 0]])
            ->assertOk()->assertJsonPath('data.points.present', 4);

        $this->deleteJson("/api/v1/admin/lessons/categories/{$category['uuid']}")->assertNoContent();
        $this->assertNull(Lesson::query()->where('uuid', $lesson['uuid'])->value('lesson_category_id'), 'دروسُ التصنيف المحذوف تبقى بلا تصنيف');
        $this->assertSame(0, LessonCategory::query()->count());

        $this->getJson('/api/v1/admin/lessons')->assertOk()->assertJsonCount(1, 'data.lessons');

        $this->actingAsTeacher($this->institute)->update(['can_take_lesson_attendance' => true]);
        $this->getJson('/api/v1/admin/lessons')->assertForbidden();
    }

    public function test_a_student_and_a_guardian_read_the_lesson_record(): void
    {
        $student = $this->students['ali'];
        $user = User::factory()->create();
        $student->update(['user_id' => $user->id]);
        $lesson = Lesson::factory()->create(['institute_id' => $this->institute->id, 'title' => 'غزوة بدر']);
        $session = app(OpenLessonSession::class)->handle($lesson);
        app(TakeLessonAttendance::class)->handle($session, [$student->id => ['status' => 'present']]);

        App::make(PermissionRegistrar::class)->setPermissionsTeamId($this->institute->id);
        $user->assignRole('student');
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/v1/student/me/lessons')
            ->assertOk()
            ->assertJsonPath('data.summary.present', 1)
            ->assertJsonPath('data.records.0.lesson', 'غزوة بدر')
            ->assertJsonPath('data.points', 2);

        $guardian = $this->actingAsGuardian($this->institute);
        GuardianStudent::create([
            'guardian_id' => $guardian->id, 'student_id' => $student->id, 'relation' => GuardianRelation::Father,
            'is_primary' => true, 'can_view_reports' => true, 'can_submit_excuses' => true,
        ]);

        $this->getJson("/api/v1/guardian/children/{$student->uuid}/lessons")->assertOk()->assertJsonPath('data.summary.present', 1);
        $this->getJson("/api/v1/guardian/children/{$this->students['zaid']->uuid}/lessons")->assertNotFound();

        $this->institute->forceFill(['features' => ['lessons' => false]])->save();
        $this->getJson("/api/v1/guardian/children/{$student->uuid}/lessons")->assertNotFound();
    }
}
