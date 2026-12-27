<?php

namespace Tests\Feature;

use App\Actions\AssignUserRole;
use App\Enums\PanelRole;
use App\Models\AbsenceExcuse;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Badge;
use App\Models\Circle;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institute;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ م.11.2b — مسحُ كلِّ صفحةٍ ونقطةٍ بلا معاملاتٍ في المسار، في تخطيط `per_institute`: لا يسقط منها شيءٌ
 * بخطأ خادم. الغايةُ ما يقرأ جدولاً قبل أن يُحسم ملفُّ المعهد، أو يقرأ معهداً من ملف غيره — لا صحّةُ
 * محتوى كل صفحة، فتلك لها اختباراتُها في التخطيط `single`.
 */
class PerInstituteRouteSweepTest extends TestCase
{
    use UsesInstituteFiles;

    private Institute $institute;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        $this->institute = $this->createInstituteWithFile('معهد النور');
        $this->createInstituteWithFile('معهد الفرقان');
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_every_panel_page_renders_for_an_institute_director(): void
    {
        $this->assertPanelPagesRender($this->account(PanelRole::Admin));
    }

    public function test_every_panel_page_renders_for_a_developer(): void
    {
        $developer = User::factory()->create();
        $developer->assignGlobalRole(PanelRole::Developer->value);

        $this->assertPanelPagesRender($developer);
    }

    /**
     * ✅ 2026-11-30 — الصفحاتُ العامة على المركزية وحدها: الرئيسيةُ سقطت بـ500 في الإنتاج بعد النقل لأن أرقامها كانت تعدّ
     * جداولَ المعاهد في المركزية، والمسحُ كان يمرّ على ما خلف الدخول وحده.
     */
    public function test_every_public_page_renders_for_a_visitor(): void
    {
        $this->instituteDatabases()->run($this->institute, fn () => Student::factory()->count(2)->create(['institute_id' => $this->institute->id]));

        $failures = [];

        foreach ($this->parameterlessGetRoutes(authenticated: false) as $uri) {
            $response = $this->get('/'.$uri);
            // صفحةٌ أو ملفٌّ يُنزَّل (تطبيقٌ أو خريطةُ موقع): الرمزُ من الاستجابة الأصلية في الحالين.
            $status = $response->baseResponse->getStatusCode();

            if ($status >= 500) {
                $failures[] = "{$uri} → {$status}: ".mb_substr((string) ($response->exception?->getMessage() ?? ''), 0, 200);
            }
        }

        $this->assertSame([], $failures);
    }

    public function test_every_api_endpoint_answers_for_an_institute_director(): void
    {
        $this->assertApiAnswers($this->account(PanelRole::Admin));
    }

    public function test_every_api_endpoint_answers_for_a_teacher(): void
    {
        $teacher = $this->instituteDatabases()->run($this->institute, fn (): Teacher => Teacher::factory()->create(['institute_id' => $this->institute->id]));

        $this->assertApiAnswers(User::query()->findOrFail($teacher->user_id));
    }

    public function test_every_api_endpoint_answers_for_a_guardian(): void
    {
        $guardian = $this->instituteDatabases()->run($this->institute, fn (): Guardian => Guardian::factory()->create(['institute_id' => $this->institute->id]));

        $this->assertApiAnswers(User::query()->findOrFail($guardian->user_id));
    }

    /**
     * صفحاتُ خطة التوحيد ونقاطُها فوق معهدٍ فيه بيانات: بعضُها يقرأ المركزيةَ (الحسابات) وملفَّ المعهد معاً.
     */
    public function test_the_parity_pages_and_endpoints_answer_over_real_records(): void
    {
        $account = function (PanelRole $role): User {
            $user = User::factory()->create();
            $this->app->make(AssignUserRole::class)->system($user, $role, $this->institute);

            return $user;
        };
        [$studentUser, $guardianUser, $teacherUser] = [$account(PanelRole::Student), $account(PanelRole::Guardian), $account(PanelRole::Teacher)];
        $supervisor = $account(PanelRole::Supervisor);
        $admin = $account(PanelRole::Admin);
        $developer = User::factory()->create();
        $developer->assignGlobalRole(PanelRole::Developer->value);
        $this->institute->forceFill(['settings' => ['library' => ['enabled' => true]], 'features' => ['lessons' => true]])->save();

        [$student, $teacher, $award] = $this->instituteDatabases()->run($this->institute, function () use ($studentUser, $guardianUser, $teacherUser, $supervisor): array {
            $id = $this->institute->id;
            $course = Course::factory()->current()->create(['institute_id' => $id]);
            $shift = Shift::factory()->create(['course_id' => $course->id]);
            $circle = CourseCircle::factory()->create(['course_id' => $course->id, 'shift_id' => $shift->id, 'circle_id' => Circle::factory()->create(['institute_id' => $id])->id]);
            $student = Student::factory()->create(['institute_id' => $id, 'user_id' => $studentUser->id]);
            Enrollment::factory()->create(['course_circle_id' => $circle->id, 'student_id' => $student->id]);
            Student::factory()->create(['institute_id' => $id]);
            Guardian::factory()->create(['institute_id' => $id, 'user_id' => $guardianUser->id])
                ->students()->attach($student->id, ['uuid' => (string) Str::uuid(), 'relation' => 'father']);
            $teacher = Teacher::factory()->create(['institute_id' => $id, 'user_id' => $teacherUser->id]);
            CourseCircleTeacher::create(['course_circle_id' => $circle->id, 'teacher_id' => $teacher->id, 'role' => 'main', 'joined_on' => now()->subMonth()]);
            $session = AttendanceSession::factory()->create(['course_circle_id' => $circle->id, 'session_date' => today()]);
            Attendance::factory()->create(['attendance_session_id' => $session->id, 'student_id' => $student->id]);
            TeacherAttendance::factory()->create(['attendance_session_id' => $session->id, 'teacher_id' => $teacher->id]);
            $badge = Badge::factory()->create(['institute_id' => $id]);
            $award = StudentBadge::factory()->create(['student_id' => $student->id, 'badge_id' => $badge->id, 'awarded_by' => $supervisor->id]);
            AbsenceExcuse::factory()->create(['student_id' => $student->id, 'submitted_by' => $guardianUser->id]);
            Announcement::query()->create(['institute_id' => $id, 'title' => 'إعلان', 'body' => 'نص', 'audience' => ['students', 'guardians', 'teachers'], 'published_at' => now()->subHour()]);

            return [$student, $teacher, $award];
        });

        $sections = ['attendance', 'memorization', 'behavior', 'achievements', 'library', 'lessons'];
        $pages = [
            [$studentUser, [...array_map(fn (string $section): string => "my/{$section}", $sections), 'my/announcements']],
            [$guardianUser, [...array_map(fn (string $section): string => "children/{$student->uuid}/{$section}", $sections), 'my/excuses', 'my/announcements']],
            [$teacherUser, ['attendance-log', 'circles-list', 'my/announcements', 'badges', 'badges/awards']],
            [$supervisor, ['attendance-log', 'circles-list', 'students-unassigned', 'badges', 'badges/awards']],
        ];

        foreach ($pages as [$user, $uris]) {
            foreach ($uris as $uri) {
                $this->assertSame(200, $this->actingAs($user)->get('/'.$uri)->status(), $uri);
            }
        }

        $endpoints = [
            [$teacherUser, ['badges/awards', "students/{$student->uuid}/badges"]],
            [$supervisor, ['teacher-attendance?range=week', "teacher-attendance/{$teacher->uuid}?range=week", 'badges/awards', 'credentials/export']],
            [$developer, ['institutes-overview', 'contact-messages', 'system/devices', 'system/change-log', 'system/app-releases']],
        ];

        foreach ($endpoints as [$user, $uris]) {
            Sanctum::actingAs($user, ['*']);

            foreach ($uris as $uri) {
                $this->assertSame(200, $this->getJson('/api/v1/admin/'.$uri, ['X-Institute' => $this->institute->uuid])->baseResponse->getStatusCode(), $uri);
            }
        }

        Sanctum::actingAs($admin, ['*']);
        $this->deleteJson("/api/v1/admin/student-badges/{$award->uuid}")->assertOk();
        $this->deleteJson("/api/v1/admin/students/{$student->uuid}")->assertNoContent();
        $this->putJson("/api/v1/admin/users/{$supervisor->id}/librarian", ['grant' => true])->assertOk()->assertJsonPath('data.is_librarian', true);

        Sanctum::actingAs($supervisor, ['*']);
        $this->putJson('/api/v1/auth/account', ['first_name' => 'سعد', 'last_name' => 'النجار', 'email' => $supervisor->email])->assertOk();
        $this->deleteJson('/api/v1/auth/account', ['password' => 'password'])->assertNoContent();
        $this->assertNull(User::query()->find($supervisor->id));
    }

    private function assertApiAnswers(User $user): void
    {
        Sanctum::actingAs($user, ['*']);

        $failures = [];

        foreach ($this->parameterlessGetRoutes('api/') as $uri) {
            $status = $this->getJson('/'.$uri)->status();

            if ($status >= 500) {
                $failures[] = "{$uri} → {$status}: ".mb_substr((string) ($this->getJson('/'.$uri)->exception?->getMessage() ?? ''), 0, 200);
            }
        }

        $this->assertSame([], $failures);
    }

    private function assertPanelPagesRender(User $user): void
    {
        $failures = [];

        foreach ($this->parameterlessGetRoutes() as $uri) {
            $response = $this->actingAs($user)->get('/'.$uri);

            if ($response->status() >= 500) {
                $failures[] = "{$uri} → {$response->status()}: ".mb_substr((string) ($response->exception?->getMessage() ?? ''), 0, 200);
            }
        }

        $this->assertSame([], $failures);
    }

    private function account(PanelRole $role): User
    {
        $user = User::factory()->create();
        $this->app->make(AssignUserRole::class)->system($user, $role, $this->institute);

        return $user;
    }

    /**
     * مساراتُ GET بلا معاملات، خلف الدخول — عدا ما يُنزِّل ملفّاً أو يخرج من الجلسة.
     *
     * @return list<string>
     */
    private function parameterlessGetRoutes(string $prefix = '', bool $authenticated = true): array
    {
        return collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => in_array('GET', $route->methods(), true))
            ->filter(fn (Route $route): bool => ! str_contains($route->uri(), '{'))
            ->filter(fn (Route $route): bool => $prefix === '' ? ! str_starts_with($route->uri(), 'api/') : str_starts_with($route->uri(), $prefix))
            ->filter(fn (Route $route): bool => $authenticated === collect($route->gatherMiddleware())->contains(fn ($middleware): bool => is_string($middleware) && str_starts_with($middleware, 'auth')))
            ->reject(fn (Route $route): bool => (bool) preg_match('#(csv|print|export|template|download|logout|livewire|sanctum|_boost|storage|^flux/)#', $route->uri()))
            ->map(fn (Route $route): string => $route->uri())
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
