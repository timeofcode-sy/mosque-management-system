<?php

namespace Tests\Feature\Authorization;

use App\Models\CourseCircle;
use App\Models\Curriculum;
use App\Models\CurriculumItem;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * حدُّ المعهد على السجلّ لا على الطريق وحده.
 *
 * فحصُ الصلاحية يقول «يملك reports.view في معهده»، ولا يقول إن الحلقةَ في الرابط من معهده.
 * كان تغييرُ رقمٍ في الرابط يفتح تقاريرَ معهدٍ آخر وملفّاتِ طلابه، وتغييرُ خاصيّةٍ في المتصفّح
 * يحذف طالبَه — وكان مشرفٌ يبدّل كلمةَ مرور أستاذٍ في معهدٍ آخر ويستلمها فيدخل حسابَه.
 * فكلُّ ما هنا: معهدُ الفاعل يعمل، والمعهدُ الآخر 404 أو رفض، والسجلُّ الآخر لم يُمسّ.
 */
class CrossInstituteIsolationTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private Institute $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->other = Institute::factory()->create();
    }

    private function foreignCircle(): CourseCircle
    {
        $circle = CourseCircle::factory()->create();
        $circle->circle->update(['institute_id' => $this->other->id]);
        $circle->course->update(['institute_id' => $this->other->id]);

        return $circle->refresh();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function printRoutes(): array
    {
        return [
            'التفقّد اليومي' => ['reports.print.circle', 'circle'],
            'النقاط' => ['reports.print.points', 'circle'],
            'ترتيب الدوام' => ['reports.print.shift', 'shift'],
            'ملف الطالب' => ['reports.print.student', 'student'],
        ];
    }

    #[DataProvider('printRoutes')]
    public function test_print_reports_answer_404_for_another_institute(string $route, string $kind): void
    {
        $foreign = $this->foreignCircle();
        $own = $this->makeCourseCircle();

        [$theirs, $ours] = match ($kind) {
            'circle' => [$foreign, $own],
            'shift' => [$foreign->shift, $this->shift],
            'student' => [
                Student::factory()->create(['institute_id' => $this->other->id]),
                Student::factory()->create(['institute_id' => $this->institute->id]),
            ],
        };

        $this->get(route($route, $theirs))->assertNotFound();
        $this->get(route($route, $ours))->assertOk();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function boundPages(): array
    {
        return [
            'صفحة الحلقة' => ['circles.show'],
            'كشف التفقّد' => ['attendance.take'],
            'ملف الطالب' => ['students.show'],
            'تعديل الطالب' => ['students.edit'],
        ];
    }

    #[DataProvider('boundPages')]
    public function test_pages_bound_to_a_record_answer_404_for_another_institute(string $route): void
    {
        $record = str_starts_with($route, 'students.')
            ? Student::factory()->create(['institute_id' => $this->other->id])
            : $this->foreignCircle();

        $this->get(route($route, $record))->assertNotFound();
    }

    public function test_opening_attendance_on_a_foreign_circle_writes_nothing(): void
    {
        $foreign = $this->foreignCircle();

        $this->get(route('attendance.take', $foreign))->assertNotFound();

        $this->assertDatabaseMissing('attendance_sessions', ['course_circle_id' => $foreign->id]);
    }

    public function test_a_livewire_action_cannot_delete_a_student_of_another_institute(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->other->id]);

        Livewire::test('pages::students.index')
            ->call('delete', $student->id)
            ->assertNotFound();

        $this->assertNotSoftDeleted($student);
    }

    public function test_a_tampered_property_cannot_enroll_a_foreign_student(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $student = Student::factory()->create(['institute_id' => $this->other->id]);

        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->set('enrollStudentId', $student->id)
            ->call('enroll')
            ->assertNotFound();

        $this->assertDatabaseMissing('enrollments', ['student_id' => $student->id]);
    }

    public function test_a_tampered_item_id_cannot_overwrite_an_item_of_another_curriculum(): void
    {
        $ours = Curriculum::factory()->create(['institute_id' => $this->institute->id]);
        $theirs = CurriculumItem::factory()->create([
            'curriculum_id' => Curriculum::factory()->create(['institute_id' => $this->other->id])->id,
            'name' => 'بندُهم',
        ]);

        Livewire::test('pages::curricula.index')
            ->call('createItem', $ours->getRouteKey())
            ->set('editingItemId', $theirs->id)
            ->set('itemName', 'مخطوف')
            ->call('saveItem')
            ->assertNotFound();

        $this->assertSame('بندُهم', $theirs->refresh()->name);
        $this->assertNotSame($ours->id, $theirs->curriculum_id);
    }

    private function foreignAccount(): User
    {
        $user = User::factory()->create(['password' => 'original-secret']);
        $teacher = Teacher::factory()->create(['institute_id' => $this->other->id, 'user_id' => $user->id]);
        $this->assignInstituteRole($user, $this->other, 'teacher');

        return $teacher->user->refresh();
    }

    public function test_the_panel_cannot_change_the_password_of_an_account_in_another_institute(): void
    {
        $victim = $this->foreignAccount();

        Livewire::test('pages::credentials.index')
            ->set('targetUserId', $victim->id)
            ->call('changePassword')
            ->assertSet('issuedPassword', null);

        $this->assertTrue(Hash::check('original-secret', $victim->refresh()->password));
    }

    public function test_the_api_cannot_change_the_password_or_lock_an_account_in_another_institute(): void
    {
        $victim = $this->foreignAccount();
        $this->actingAsAdministrator($this->institute, 'admin');

        $this->postJson("/api/v1/admin/users/{$victim->id}/password")
            ->assertStatus(422)
            ->assertJsonMissingPath('credentials');
        $this->postJson("/api/v1/admin/users/{$victim->id}/activation", ['is_active' => false])
            ->assertStatus(422);

        $victim->refresh();
        $this->assertTrue(Hash::check('original-secret', $victim->password));
        $this->assertTrue((bool) $victim->is_active);
    }

    public function test_a_role_cannot_be_granted_to_capture_an_account_from_another_institute(): void
    {
        $victim = $this->foreignAccount();
        $this->actingAsAdministrator($this->institute, 'admin');

        // إسنادُ دورٍ في معهد الفاعل كان يجعل الحسابَ «في معهده» فيبدّل كلمتَه بعدها.
        $this->postJson("/api/v1/admin/users/{$victim->id}/roles", ['role' => 'student'])->assertStatus(422);

        $this->assertSame([$this->other->id], $victim->refresh()->instituteIds());
    }

    public function test_a_global_role_still_reaches_every_institute(): void
    {
        $victim = $this->foreignAccount();
        $developer = User::factory()->create();
        $developer->assignGlobalRole('developer');
        Sanctum::actingAs($developer, ['*']);

        $this->postJson("/api/v1/admin/users/{$victim->id}/password")->assertOk();
    }
}
