<?php

namespace Tests\Feature\Livewire;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\SessionStatus;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonAttendance;
use App\Models\LessonCategory;
use App\Models\LessonSession;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.12.2 — صفحاتُ الدروس الجماعية في اللوحة: الإدارة، والتسجيلُ بالبحث وبقارئ الباركود، والإنهاء، والتقارير،
 * وبطاقاتُ الطلاب ذاتُ رمز QR، ومفتاحُ الأستاذ في بطاقته.
 */
class LessonsScreenTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private Student $ali;

    private Student $omar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $courseCircle = $this->makeCourseCircle('حلقة الصديق');

        $this->ali = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'علي']);
        $this->omar = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'عمر']);

        foreach ([$this->ali, $this->omar] as $student) {
            Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);
        }
    }

    public function test_the_manager_creates_a_category_and_a_weekly_lesson(): void
    {
        Livewire::test('pages::lessons.index')
            ->call('openCategories')
            ->set('categoryForm.name', 'سلسلة السيرة')
            ->call('saveCategory')
            ->assertHasNoErrors();

        $category = LessonCategory::query()->sole();

        Livewire::test('pages::lessons.index')
            ->call('create')
            ->set('form.title', 'مجلس التفسير')
            ->set('form.lesson_category_id', (string) $category->id)
            ->set('form.schedule', 'weekly')
            ->set('form.weekdays', ['5'])
            ->set('form.starts_on', '2026-11-01')
            ->set('form.start_time', '17:00')
            ->call('save')
            ->assertHasNoErrors();

        $lesson = Lesson::query()->sole();
        $this->assertSame([5], $lesson->weekdays);
        $this->assertSame($category->id, $lesson->lesson_category_id);
        $this->assertTrue($lesson->include_unassigned, 'الطلابُ بلا حلقةٍ في جمهور درس المعهد ما لم يُطفأ الخيار');

        Livewire::test('pages::lessons.index')
            ->call('edit', $lesson->id)
            ->assertSet('form.include_unassigned', true)
            ->set('form.include_unassigned', false)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertFalse($lesson->refresh()->include_unassigned);

        Livewire::test('pages::lessons.index')
            ->call('create')
            ->set('form.title', 'درس للحلقات')
            ->set('form.audience', 'circles')
            ->call('save')
            ->assertHasErrors(['form.circle_ids']);

        $this->get(route('lessons.index', ['date' => '2026-11-06']))->assertOk()->assertSee('مجلس التفسير');
    }

    public function test_the_scanner_the_search_and_completion_record_attendance(): void
    {
        $lesson = Lesson::factory()->create(['institute_id' => $this->institute->id, 'start_time' => null]);

        // الرابطُ من «دروس اليوم» بمعرّف الدرس (uuid: HasUuid::getRouteKeyName).
        $this->get(route('lessons.index'))->assertOk()->assertSee(route('lessons.take', ['lesson' => $lesson, 'date' => Carbon::today()->toDateString()]), false);
        $this->get(route('lessons.take', ['lesson' => $lesson]))->assertOk()->assertSee($this->ali->full_name);

        $page = Livewire::test('pages::lessons.take', ['lesson' => $lesson])
            // قارئُ الباركود يكتب رمزَ البطاقة ثم Enter.
            ->set('search', 'nuzuln://s/'.$this->ali->uuid)
            ->call('submitSearch')
            ->assertSet('search', '');

        $session = LessonSession::query()->sole();
        $row = LessonAttendance::query()->where('student_id', $this->ali->id)->sole();
        $this->assertSame(AttendanceStatus::Present, $row->status);
        $this->assertSame(AttendanceMethod::Scan, $row->method);

        $page->set('search', (string) $this->ali->registration_no)->call('submitSearch');
        $this->assertSame(1, LessonAttendance::query()->count(), 'التكرارُ لا يضيف صفّاً');

        $page->call('complete');

        $this->assertSame(SessionStatus::Completed, $session->refresh()->status);
        $this->assertSame(AttendanceStatus::Absent, LessonAttendance::query()->where('student_id', $this->omar->id)->value('status'));

        $page->call('setStatus', $this->omar->id, 'excused');
        $this->assertSame(AttendanceStatus::Excused, LessonAttendance::query()->where('student_id', $this->omar->id)->value('status'));

        $this->get(route('lessons.session.print', $session))->assertOk()->assertSee($this->ali->full_name);
        $this->get(route('lessons.reports'))->assertOk();
        $this->get(route('lessons.print', ['from' => Carbon::today()->toDateString(), 'to' => Carbon::today()->toDateString()]))
            ->assertOk()
            ->assertSee('100%');
    }

    public function test_a_card_from_another_institute_is_refused(): void
    {
        $lesson = Lesson::factory()->create(['institute_id' => $this->institute->id]);
        $stranger = Student::factory()->create();

        Livewire::test('pages::lessons.take', ['lesson' => $lesson])
            ->set('search', 'nuzuln://s/'.$stranger->uuid)
            ->call('submitSearch');

        $this->assertSame(0, LessonAttendance::query()->count());
    }

    public function test_student_cards_print_with_the_qr_of_each_student(): void
    {
        $this->get(route('student-cards.index'))->assertOk()->assertSee($this->ali->full_name);

        $this->get(route('student-cards.print', ['students' => (string) $this->ali->id]))
            ->assertOk()
            ->assertSee($this->ali->full_name)
            ->assertDontSee($this->omar->full_name)
            ->assertSee('<svg', false)
            ->assertSee((string) $this->ali->registration_no)
            ->assertSee((string) $this->ali->birth_date->year)
            ->assertSee('data-test="card-birth-year"', false)
            ->assertSee('مَنْ غَدَا إِلَى الْمَسْجِدِ أَوْ رَاحَ أَعَدَّ اللَّهُ لَهُ نُزُلًا مِنَ الْجَنَّةِ كُلَّمَا غَدَا أَوْ رَاحَ')
            ->assertSee('data-test="card-back"', false)
            ->assertSee('cards-page--back', false)
            ->assertSee('قِيمَةُ الإِنْسَانِ مَا يُحْسِنُهُ ... أَكْثَرَ الإِنْسَانُ مِنْهُ أَوْ أَقَلّ')
            ->assertDontSee('data-test="card-photo"', false);

        // الطالبُ ذو الصورة تُطبع صورتُه في إطارها، ومن لا صورةَ له ظِلٌّ مكانَها.
        $this->ali->update(['photo_path' => 'students/ali.jpg']);

        $this->get(route('student-cards.print', ['students' => (string) $this->ali->id]))
            ->assertOk()
            ->assertSee('data-test="card-photo"', false)
            ->assertSee('students/ali.jpg', false);
    }

    public function test_a_teacher_with_the_switch_reaches_the_lessons_but_not_their_management(): void
    {
        $user = User::factory()->create();
        Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id, 'can_take_lesson_attendance' => true]);
        $this->assignRole($user, 'teacher');
        $this->actingAs($user);

        $this->get(route('lessons.index'))->assertOk()->assertDontSee('درس جديد');
        $this->get(route('lessons.reports'))->assertOk();
        $this->get(route('student-cards.index'))->assertForbidden();

        $this->actingAs(tap(User::factory()->create(), function (User $other): void {
            Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $other->id]);
            $this->assignRole($other, 'teacher');
        }));
        $this->get(route('lessons.index'))->assertForbidden();
    }

    public function test_the_teacher_card_carries_the_lessons_switch(): void
    {
        Livewire::test('pages::teachers.index')
            ->call('create')
            ->assertSee('تسجيل حضور الدروس الجماعية')
            ->set('display_name', 'الأستاذ أنس')
            ->set('can_take_lesson_attendance', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Teacher::query()->where('display_name', 'الأستاذ أنس')->sole()->can_take_lesson_attendance);
    }
}
