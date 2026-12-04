<?php

namespace Tests\Feature\Api;

use App\Enums\TeacherRole;
use App\Models\AttendanceSession;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentPoint;
use App\Models\Teacher;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.3.0 — الأستاذُ يكتب في حلقاته وحدها.
 *
 * كان `sync.push` يكفيه ليتفقّد ويسمّع ويمنح النقاط لأي حلقةٍ في معهده، ويحذف نقاطاً منحها غيرُه، بطلبٍ يكتبه
 * بيده. والرفضُ يقع في `failed[]` على العملية وحدها (لا 403 على الدفعة)، فلا يُسقط تفقّدَ حلقته معه. والمشرفُ
 * ومن فوقه على حالهم: يكتبون في أي حلقةٍ من معهدهم.
 */
class TeacherCircleScopeTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private CourseCircle $mine;

    private CourseCircle $theirs;

    private Student $myStudent;

    private Student $theirStudent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
        $this->mine = $this->makeCourseCircle();
        $this->theirs = $this->makeCourseCircle();

        $this->myStudent = Student::factory()->create(['institute_id' => $this->institute->id]);
        $this->theirStudent = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $this->mine->id, 'student_id' => $this->myStudent->id]);
        Enrollment::factory()->create(['course_circle_id' => $this->theirs->id, 'student_id' => $this->theirStudent->id]);
    }

    private function actingAsTheTeacher(): Teacher
    {
        $teacher = $this->actingAsTeacher($this->institute);
        CourseCircleTeacher::create(['course_circle_id' => $this->mine->id, 'teacher_id' => $teacher->id, 'role' => TeacherRole::Main]);

        return $teacher;
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array{applied: array<int, string>, failed: array<int, array{op_uuid: string, message: string}>}
     */
    private function push(array $op): array
    {
        $op['op_uuid'] ??= (string) Str::uuid7();

        return $this->postJson('/api/v1/sync/push', ['operations' => [$op]])->assertOk()->json();
    }

    private function sessionOf(CourseCircle $courseCircle): AttendanceSession
    {
        return AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id, 'session_date' => '2026-11-09']);
    }

    public function test_a_teacher_opens_and_takes_his_own_circle(): void
    {
        $this->actingAsTheTeacher();

        $result = $this->push(['type' => 'attendance.session.open', 'course_circle_uuid' => $this->mine->uuid, 'session_date' => '2026-11-09']);

        $this->assertSame([], $result['conflicts']);
        $this->assertCount(1, $result['applied']);
    }

    public function test_a_teacher_cannot_open_or_take_another_teachers_circle(): void
    {
        $this->actingAsTheTeacher();
        $session = $this->sessionOf($this->theirs);

        $open = $this->push(['type' => 'attendance.session.open', 'course_circle_uuid' => $this->theirs->uuid, 'session_date' => '2026-11-10']);
        $take = $this->push(['type' => 'attendance.take', 'session_uuid' => $session->uuid, 'attendances' => [
            ['student_uuid' => $this->theirStudent->uuid, 'status' => 'absent'],
        ]]);
        $complete = $this->push(['type' => 'attendance.session.complete', 'session_uuid' => $session->uuid]);

        foreach ([$open, $take, $complete] as $result) {
            $this->assertSame([], $result['applied']);
            $this->assertCount(1, $result['conflicts']);
        }

        $this->assertSame(1, AttendanceSession::query()->where('course_circle_id', $this->theirs->id)->count());
    }

    public function test_a_teacher_cannot_recite_or_award_for_a_student_outside_his_circles(): void
    {
        $this->actingAsTheTeacher();
        $session = $this->sessionOf($this->theirs);

        $recite = $this->push(['type' => 'recitation.save', 'session_uuid' => $session->uuid, 'student_uuid' => $this->theirStudent->uuid, 'recitation' => [
            'from_surah' => 67, 'from_ayah' => 1, 'to_surah' => 67, 'to_ayah' => 30, 'grade' => 'excellent', 'juz' => 29,
        ]]);
        $award = $this->push(['type' => 'points.award', 'student_uuid' => $this->theirStudent->uuid, 'points' => 5, 'reason' => 'behavior']);

        $this->assertCount(1, $recite['conflicts']);
        $this->assertCount(1, $award['conflicts']);
        $this->assertSame(0, StudentPoint::query()->count());
    }

    public function test_a_teacher_awards_his_own_student(): void
    {
        $this->actingAsTheTeacher();

        $result = $this->push(['type' => 'points.award', 'student_uuid' => $this->myStudent->uuid, 'points' => 5, 'reason' => 'behavior']);

        $this->assertSame([], $result['conflicts']);
        $this->assertSame(1, StudentPoint::query()->count());
    }

    public function test_a_teacher_deletes_only_points_he_gave(): void
    {
        $teacher = $this->actingAsTheTeacher();
        $someoneElse = StudentPoint::factory()->create(['student_id' => $this->myStudent->id, 'points' => 2, 'awarded_by' => null]);
        $his = StudentPoint::factory()->create(['student_id' => $this->myStudent->id, 'points' => 2, 'awarded_by' => $teacher->user_id]);

        $refused = $this->push(['type' => 'points.delete', 'point_uuid' => $someoneElse->uuid]);
        $allowed = $this->push(['type' => 'points.delete', 'point_uuid' => $his->uuid]);

        $this->assertCount(1, $refused['conflicts']);
        $this->assertSame([], $allowed['conflicts']);
        $this->assertNotSoftDeleted($someoneElse);
    }

    public function test_a_supervisor_writes_in_any_circle_of_the_institute(): void
    {
        $this->actingAsAdministrator($this->institute, 'supervisor');

        $result = $this->push(['type' => 'attendance.session.open', 'course_circle_uuid' => $this->theirs->uuid, 'session_date' => '2026-11-10']);
        $award = $this->push(['type' => 'points.award', 'student_uuid' => $this->theirStudent->uuid, 'points' => 1, 'reason' => 'behavior']);

        $this->assertSame([], $result['conflicts']);
        $this->assertSame([], $award['conflicts']);
    }
}
