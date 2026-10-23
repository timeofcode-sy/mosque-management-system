<?php

namespace Tests\Feature\Livewire;

use App\Actions\SaveRecitation;
use App\Enums\EnrollmentStatus;
use App\Enums\RecitationGrade;
use App\Models\AttendanceSession;
use App\Models\CourseCircle;
use App\Models\CurriculumItem;
use App\Models\Enrollment;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Queries\StudentPointsQuery;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * تسميعُ الحديث والمتون في صفحة التسميع: القسمُ، والبندُ ومداه بالأرقام، والنقاط، وصلاحيةُ الأستاذ.
 */
class CurriculumRecitationTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private CourseCircle $courseCircle;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->seed(CurriculumSeeder::class);
        $this->courseCircle = $this->makeCourseCircle('حلقة الفاروق');
        $this->student = $this->enroll();
    }

    public function test_the_form_always_opens_on_quran_even_after_a_hadith_recitation(): void
    {
        $this->saveHadith('arbaeen-1', 1, 10);

        $component = $this->recitations()->call('openRecitation');

        $this->assertSame('quran', $component->get('category'));
        $this->assertNull($component->get('curriculumItemId'));
    }

    public function test_switching_to_hadith_resumes_after_the_last_hadith(): void
    {
        $this->saveHadith('arbaeen-1', 1, 10);

        $component = $this->recitations()->call('openRecitation')->set('category', 'hadith');

        $this->assertSame($this->item('arbaeen-1')->id, $component->get('curriculumItemId'));
        $this->assertSame(11, $component->get('fromAyah'));
        $this->assertSame(42, $component->get('toAyah'));
    }

    public function test_a_finished_item_moves_on_to_the_next_one(): void
    {
        $this->saveHadith('arbaeen-1', 1, 42);

        $component = $this->recitations()->call('openRecitation')->set('category', 'hadith');

        $this->assertSame($this->item('arbaeen-2')->id, $component->get('curriculumItemId'));
        $this->assertSame(1, $component->get('fromAyah'));
        $this->assertSame(40, $component->get('toAyah'));
    }

    public function test_a_hadith_recitation_is_saved_with_points_per_new_hadith(): void
    {
        $this->recitations()
            ->call('openRecitation')
            ->set('category', 'hadith')
            ->set('curriculumItemId', $this->item('arbaeen-1')->id)
            ->set('fromAyah', 1)
            ->set('toAyah', 5)
            ->set('grade', RecitationGrade::Excellent->value)
            ->assertSet('preview.points', 25.0)
            ->call('saveRecitation')
            ->assertHasNoErrors();

        $log = MemorizationLog::query()->sole();

        $this->assertSame($this->item('arbaeen-1')->id, $log->curriculum_item_id);
        $this->assertNull($log->from_surah);
        $this->assertSame([1, 5], [$log->from_ayah, $log->to_ayah]);
        // خمسة أحاديث × خمس نقاط (hadith_per_item) × ممتاز.
        $this->assertSame(25.0, (float) $log->points);
        $this->assertSame('الأربعون النبوية (1) 1–5', $log->rangeLabel());

        // ونقاطُه تُجمع على الحديث لا على القرآن.
        $totals = app(StudentPointsQuery::class)->forStudent($this->student, '2026-01-01', '2026-12-31');
        $this->assertSame(25.0, $totals['hadith']);
        $this->assertSame(0.0, $totals['quran']);
    }

    public function test_repeated_hadiths_earn_nothing_and_mutun_count_by_bayt(): void
    {
        $this->saveHadith('arbaeen-1', 1, 5);
        $repeat = $this->saveHadith('arbaeen-1', 3, 8);

        // 3–5 مكرّرة، فالجديد ثلاثة أحاديث فقط.
        $this->assertSame(15.0, (float) $repeat->points);

        $mutun = $this->saveItem('bayquniyyah', 1, 10, RecitationGrade::Good);

        // عشرة أبيات × نقطة (mutun_per_bayt) × جيد (60%).
        $this->assertSame(6.0, (float) $mutun->points);
    }

    public function test_a_range_outside_the_item_is_refused(): void
    {
        $this->expectException(RuntimeException::class);

        $this->saveHadith('arbaeen-1', 40, 43);
    }

    public function test_a_hadith_recitation_is_corrected_in_place(): void
    {
        $log = $this->saveHadith('arbaeen-1', 1, 5);

        $this->recitations()
            ->call('editRecitation', $log->uuid)
            ->assertSet('category', 'hadith')
            ->assertSet('curriculumItemId', $this->item('arbaeen-1')->id)
            ->assertSet('fromAyah', 1)
            ->assertSet('toAyah', 5)
            ->set('toAyah', 7)
            ->call('saveRecitation')
            ->assertHasNoErrors();

        $this->assertSame(1, MemorizationLog::query()->count());
        $this->assertSame(7, $log->refresh()->to_ayah);
        $this->assertSame(35.0, (float) $log->points);
    }

    public function test_a_teacher_without_permission_sees_hadith_and_mutun_locked(): void
    {
        $this->actingAs($this->teacherUser());

        $component = $this->recitations()->call('openRecitation');

        $this->assertSame(['quran'], $component->get('allowedCategories'));

        $component->set('category', 'hadith');

        $this->assertSame('quran', $component->get('category'));
    }

    public function test_the_server_refuses_a_hadith_recitation_from_a_teacher_without_permission(): void
    {
        $user = $this->teacherUser();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('لا تملك صلاحية تسميع الحديث.');

        $this->saveItem('arbaeen-1', 1, 5, actor: $user);
    }

    public function test_a_teacher_granted_hadith_records_it_but_not_mutun(): void
    {
        $user = $this->teacherUser(['can_recite_hadith' => true]);
        $this->actingAs($user);

        $component = $this->recitations()->call('openRecitation');

        $this->assertSame(['quran', 'hadith'], $component->get('allowedCategories'));

        $component->set('category', 'hadith')->call('saveRecitation')->assertHasNoErrors();

        $this->assertSame(1, MemorizationLog::query()->count());

        $this->expectException(RuntimeException::class);
        $this->saveItem('bayquniyyah', 1, 5, actor: $user);
    }

    public function test_a_teacher_without_permission_cannot_edit_or_delete_a_hadith_recitation(): void
    {
        $log = $this->saveHadith('arbaeen-1', 1, 5);

        $this->actingAs($this->teacherUser());

        $this->recitations()
            ->call('editRecitation', $log->uuid)
            ->assertSet('editingRecitationId', null)
            ->call('deleteRecitation', $log->uuid);

        $this->assertNotSoftDeleted($log);
    }

    public function test_the_admin_grants_permissions_from_the_teacher_card(): void
    {
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id]);

        $this->assertTrue($teacher->refresh()->can_conduct_exams);
        $this->assertFalse($teacher->can_recite_hadith);

        Livewire::test('pages::teachers.index')
            ->call('edit', $teacher->uuid)
            ->assertSet('can_conduct_exams', true)
            ->set('can_conduct_exams', false)
            ->set('can_recite_hadith', true)
            ->set('can_recite_mutun', true)
            ->call('save')
            ->assertHasNoErrors();

        $teacher->refresh();

        $this->assertFalse($teacher->can_conduct_exams);
        $this->assertTrue($teacher->can_recite_hadith);
        $this->assertTrue($teacher->can_recite_mutun);
    }

    private function saveHadith(string $code, int $from, int $to): MemorizationLog
    {
        return $this->saveItem($code, $from, $to);
    }

    private function saveItem(string $code, int $from, int $to, RecitationGrade $grade = RecitationGrade::Excellent, ?User $actor = null): MemorizationLog
    {
        return app(SaveRecitation::class)->handle(
            $this->todaySession(),
            $this->student,
            ['curriculum_item_id' => $this->item($code)->id, 'from_ayah' => $from, 'to_ayah' => $to, 'grade' => $grade->value],
            $actor ?? $this->admin,
        );
    }

    private function item(string $code): CurriculumItem
    {
        return CurriculumItem::query()->where('code', $code)->sole();
    }

    /**
     * @param  array<string, bool>  $permissions
     */
    private function teacherUser(array $permissions = []): User
    {
        $user = User::factory()->create();
        $this->assignRole($user, 'teacher');

        Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id, ...$permissions]);

        return $user->refresh();
    }

    private function recitations(): Testable
    {
        return Livewire::test('session-student-recitations', [
            'student' => $this->student,
            'session' => $this->todaySession(),
            'editable' => true,
        ]);
    }

    private function todaySession(): AttendanceSession
    {
        return $this->courseCircle->attendanceSessions()->whereDate('session_date', '2026-09-01')->sole();
    }

    private function enroll(): Student
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        Enrollment::factory()->create([
            'course_circle_id' => $this->courseCircle->id,
            'student_id' => $student->id,
            'status' => EnrollmentStatus::Active,
            'enrolled_on' => '2026-08-01',
        ]);

        Livewire::test('pages::attendance.take', ['courseCircle' => $this->courseCircle])->set('date', '2026-09-01');

        return $student;
    }
}
