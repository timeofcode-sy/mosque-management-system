<?php

namespace Tests\Feature;

use App\Enums\SessionStatus;
use App\Enums\TeacherRole;
use App\Models\AttendanceSession;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * الصفحةُ الرئيسية بحسب الدور: الإدارةُ ترى المعهد، والأستاذُ حلقاتِه، ووليُّ الأمر أبناءَه، والطالبُ نفسَه.
 */
class RoleDashboardTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_the_institute_admin_sees_the_institute(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('الطلاب في المعهد')
            ->assertSeeInOrder(['data-featured', 'نسبة حضور اليوم'], false)
            ->assertDontSee('data-test="teacher-dashboard"', false);
    }

    public function test_a_teacher_sees_only_his_circles(): void
    {
        $mine = $this->makeCourseCircle('حلقة الفجر');
        $this->makeCourseCircle('حلقة الزميل');

        $user = User::factory()->create();
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id]);
        CourseCircleTeacher::create(['course_circle_id' => $mine->id, 'teacher_id' => $teacher->id, 'role' => TeacherRole::Main, 'joined_on' => now()->subMonth()]);
        $this->assignRole($user, 'teacher');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-test="teacher-dashboard"', false)
            ->assertSeeInOrder(['data-featured', 'نسبة حضور طلابي'], false)
            ->assertSee('حلقة الفجر')
            ->assertDontSee('حلقة الزميل')
            ->assertDontSee('الطلاب في المعهد');
    }

    /**
     * جلسةُ اليوم المفتوحة كانت تُسقط الصفحة (500): `value('status')` على Eloquent يعيد الحالةَ Enum
     * لا نصّاً، و`SessionStatus::from()` لا يقبل Enum. كشفه اختبارُ الحمل على نسخة العرض.
     */
    public function test_a_teacher_with_a_session_open_today_sees_its_status(): void
    {
        $mine = $this->makeCourseCircle('حلقة الفجر');
        $user = User::factory()->create();
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id]);
        CourseCircleTeacher::create(['course_circle_id' => $mine->id, 'teacher_id' => $teacher->id, 'role' => TeacherRole::Main, 'joined_on' => now()->subMonth()]);
        $this->assignRole($user, 'teacher');
        AttendanceSession::factory()->create(['course_circle_id' => $mine->id, 'session_date' => today(), 'status' => SessionStatus::Draft]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(SessionStatus::Draft->label());
    }

    public function test_a_guardian_sees_his_children_and_a_student_himself(): void
    {
        $courseCircle = $this->makeCourseCircle('حلقة النور');
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'زيد', 'family_name' => 'الحسن']);
        Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);

        $guardianUser = User::factory()->create();
        $guardian = Guardian::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $guardianUser->id]);
        $guardian->students()->attach($student->id, ['uuid' => (string) Str::uuid(), 'relation' => 'father']);
        $this->assignRole($guardianUser, 'guardian');

        $this->actingAs($guardianUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-test="students-dashboard"', false)
            ->assertSee($student->full_name)
            ->assertSee('حلقة النور')
            ->assertDontSee('الطلاب في المعهد');

        $studentUser = User::factory()->create();
        $student->update(['user_id' => $studentUser->id]);
        $this->assignRole($studentUser, 'student');

        $this->actingAs($studentUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee($student->full_name)
            ->assertDontSee('الطلاب في المعهد');
    }
}
