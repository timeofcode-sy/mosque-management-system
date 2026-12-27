<?php

namespace Tests\Feature\Livewire;

use App\Enums\AttendanceStatus;
use App\Models\AbsenceExcuse;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Badge;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\JuzExam;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * سجلُّ الطالب في الموقع له ولوليّ أمره، والأعذارُ والإعلانات — ما كان في التطبيق وحده.
 */
class PersonalPagesTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private CourseCircle $circle;

    private Student $student;

    private Student $stranger;

    private User $studentUser;

    private User $guardianUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->circle = $this->makeCourseCircle('حلقة النور');

        $this->studentUser = User::factory()->create();
        $this->student = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'زيد', 'user_id' => $this->studentUser->id]);
        $this->stranger = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'غريب']);
        Enrollment::factory()->create(['course_circle_id' => $this->circle->id, 'student_id' => $this->student->id]);
        $this->assignRole($this->studentUser, 'student');

        $this->guardianUser = User::factory()->create();
        $guardian = Guardian::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $this->guardianUser->id]);
        $guardian->students()->attach($this->student->id, ['uuid' => (string) Str::uuid(), 'relation' => 'father']);
        $this->assignRole($this->guardianUser, 'guardian');
    }

    private function features(bool $enabled): void
    {
        $this->institute->forceFill(['settings' => ['library' => ['enabled' => $enabled]], 'features' => ['lessons' => $enabled]])->save();
    }

    public function test_the_student_and_the_guardian_open_every_section_even_when_empty(): void
    {
        $this->features(true);

        foreach (['attendance', 'memorization', 'behavior', 'achievements', 'library', 'lessons'] as $section) {
            $this->actingAs($this->studentUser)->get(route('personal.record', $section))->assertOk()->assertSee('زيد');
            $this->actingAs($this->guardianUser)->get(route('personal.child', [$this->student->uuid, $section]))->assertOk()->assertSee('زيد');
        }
    }

    public function test_each_section_shows_what_was_recorded(): void
    {
        $this->features(true);

        $session = AttendanceSession::factory()->create(['course_circle_id' => $this->circle->id, 'session_date' => today()]);
        Attendance::factory()->create([
            'attendance_session_id' => $session->id, 'student_id' => $this->student->id,
            'status' => AttendanceStatus::Late, 'late_minutes' => 7, 'note' => 'أحسن في التلاوة', 'note_polarity' => 'positive',
        ]);
        MemorizationLog::factory()->create(['student_id' => $this->student->id, 'attendance_session_id' => $session->id, 'from_surah' => 67, 'to_surah' => 67, 'from_ayah' => 1, 'to_ayah' => 5]);
        JuzExam::factory()->create(['student_id' => $this->student->id, 'juz' => 29, 'score' => 93]);
        StudentBadge::factory()->create(['student_id' => $this->student->id, 'badge_id' => Badge::factory()->create(['institute_id' => $this->institute->id, 'name' => 'وسام الهمة'])->id]);
        $book = LibraryBook::factory()->create(['institute_id' => $this->institute->id, 'title' => 'رياض الصالحين']);
        LibraryLoan::factory()->create(['library_book_id' => $book->id, 'student_id' => $this->student->id, 'returned_on' => null]);

        $expected = [
            'attendance' => ['متأخر', 'أحسن في التلاوة'],
            'memorization' => ['الملك', 'الجزء 29', '93'],
            'behavior' => ['أحسن في التلاوة', 'ملاحظة إيجابية'],
            'achievements' => ['وسام الهمة'],
            'library' => ['رياض الصالحين'],
        ];

        foreach ($expected as $section => $texts) {
            $page = $this->actingAs($this->studentUser)->get(route('personal.record', $section))->assertOk();
            $child = $this->actingAs($this->guardianUser)->get(route('personal.child', [$this->student->uuid, $section]))->assertOk();

            foreach ($texts as $text) {
                $text = $text === 'متأخر' ? AttendanceStatus::Late->label() : $text;
                $page->assertSee($text);
                $child->assertSee($text);
            }
        }
    }

    public function test_features_the_institute_stopped_have_no_page(): void
    {
        $this->features(false);

        foreach (['library', 'lessons'] as $section) {
            $this->actingAs($this->studentUser)->get(route('personal.record', $section))->assertNotFound();
        }

        $this->get(route('personal.record', 'attendance'))->assertOk()->assertDontSee(route('personal.record', 'library'));
        $this->get(route('personal.record', 'nothing'))->assertNotFound();
    }

    public function test_nobody_reads_a_record_that_is_not_theirs(): void
    {
        $this->actingAs($this->guardianUser)->get(route('personal.child', [$this->stranger->uuid, 'attendance']))->assertNotFound();
        $this->get(route('personal.record', 'attendance'))->assertNotFound();

        $this->actingAs($this->studentUser)->get(route('personal.child', [$this->student->uuid, 'attendance']))->assertNotFound();
        $this->get(route('personal.excuses'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('personal.record', 'attendance'))->assertNotFound();
    }

    public function test_the_guardian_submits_an_excuse_and_follows_it(): void
    {
        $this->actingAs($this->guardianUser);

        Livewire::test('pages::personal.excuses')
            ->call('create')
            ->assertSet('childUuid', $this->student->uuid)
            ->set('from_date', '2026-12-10')->set('to_date', '2026-12-09')->set('reason', 'سفر')
            ->call('save')
            ->assertHasErrors('to_date')
            ->set('to_date', '2026-12-11')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('سفر');

        $excuse = AbsenceExcuse::query()->sole();
        $this->assertSame($this->student->id, $excuse->student_id);
        $this->assertSame($this->guardianUser->id, $excuse->submitted_by);

        Livewire::test('pages::personal.excuses')
            ->set('childUuid', $this->stranger->uuid)
            ->set('from_date', '2026-12-10')->set('to_date', '2026-12-10')->set('reason', 'سفر')
            ->call('save')
            ->assertNotFound();
        $this->assertSame(1, AbsenceExcuse::query()->count());
    }

    public function test_each_role_reads_the_announcements_addressed_to_it(): void
    {
        $teacherUser = User::factory()->create();
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $teacherUser->id]);
        CourseCircleTeacher::create(['course_circle_id' => $this->circle->id, 'teacher_id' => $teacher->id, 'role' => 'main', 'joined_on' => now()->subMonth()]);
        $this->assignRole($teacherUser, 'teacher');

        foreach (['students' => 'رحلة الطلاب', 'guardians' => 'اجتماع الأهالي', 'teachers' => 'اجتماع الأساتذة'] as $audience => $title) {
            Announcement::query()->create([
                'institute_id' => $this->institute->id, 'title' => $title, 'body' => 'نص', 'audience' => [$audience], 'published_at' => now()->subHour(),
            ]);
        }

        $this->actingAs($this->studentUser)->get(route('personal.announcements'))->assertSee('رحلة الطلاب')->assertDontSee('اجتماع الأهالي');
        $this->actingAs($this->guardianUser)->get(route('personal.announcements'))->assertSee('اجتماع الأهالي')->assertDontSee('اجتماع الأساتذة');
        $this->actingAs($teacherUser)->get(route('personal.announcements'))->assertSee('اجتماع الأساتذة')->assertDontSee('رحلة الطلاب');
        $this->actingAs($this->admin)->get(route('personal.announcements'))->assertNotFound();
    }
}
