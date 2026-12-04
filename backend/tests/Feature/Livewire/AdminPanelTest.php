<?php

namespace Tests\Feature\Livewire;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\TeacherRole;
use App\Enums\TeacherStatus;
use App\Models\Circle;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Curriculum;
use App\Models\CurriculumItem;
use App\Models\CustomField;
use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\PersonalTrait;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentTransfer;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ShiftSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_every_admin_screen_renders(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        $routes = [
            route('dashboard'),
            route('institute.edit'),
            route('courses.index'),
            route('shifts.index'),
            route('circles.index'),
            route('circles.show', $courseCircle),
            route('students.index'),
            route('students.create'),
            route('students.show', $student),
            route('students.edit', $student),
            route('teachers.index'),
            route('curricula.index'),
            route('custom-fields.index'),
            route('traits.index'),
        ];

        foreach ($routes as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_guests_are_redirected_away_from_the_panel(): void
    {
        auth()->logout();

        $this->get(route('students.index'))->assertRedirect(route('login'));
    }

    public function test_the_institute_form_creates_the_first_institute_when_none_exists(): void
    {
        Institute::query()->forceDelete();
        $developer = User::factory()->create();
        $developer->assignGlobalRole('developer');
        $this->actingAs($developer)->withSession(['institute_id' => null]);

        Livewire::test('pages::institute.edit')
            ->set('name', 'معهد الفرقان')
            ->set('short_name', 'الفرقان')
            ->set('email', 'info@furqan.test')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('institutes', ['name' => 'معهد الفرقان', 'short_name' => 'الفرقان']);
    }

    /**
     * 🔒 1.6.6 — مديرُ معهدٍ لم يبقَ له معهد (أُغلق أو حُذف) لا يُنشئ من «بيانات المعهد» معهداً لنفسه:
     * كان الحفظُ بلا معهدٍ عامل ينشئ واحداً لأيّ مستخدم. الإنشاءُ للفريق وحده، ولغيره التسجيلُ الذاتي.
     */
    public function test_an_institute_admin_without_an_institute_cannot_create_one_from_the_institute_page(): void
    {
        $this->institute->forceDelete();
        $this->withSession(['institute_id' => null]);

        // الحارسُ في الحفظ نفسِه لا في الطريق وحده: طلبُ Livewire لا يمرّ بوسيط الطريق.
        Livewire::test('pages::institute.edit')
            ->set('name', 'معهدٌ من خارج التسجيل')
            ->call('save')
            ->assertForbidden();

        $this->assertDatabaseMissing('institutes', ['name' => 'معهدٌ من خارج التسجيل']);
    }

    /**
     * ومديرُ معهدٍ قائم يحفظ في معهده هو، أيّاً كان الاسمُ الذي يكتبه — لا معهدَ ثانياً.
     */
    public function test_renaming_from_the_institute_page_edits_the_admins_own_institute(): void
    {
        Livewire::test('pages::institute.edit')
            ->set('name', 'معهد باسمٍ آخر')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Institute::query()->count());
        $this->assertSame('معهد باسمٍ آخر', $this->institute->refresh()->name);
    }

    public function test_a_course_can_be_created_and_made_current(): void
    {
        Livewire::test('pages::courses.index')
            ->call('create')
            ->set('name', 'دورة رمضان 1448')
            ->set('starts_on', '2026-10-01')
            ->set('ends_on', '2026-12-31')
            ->set('status', CourseStatus::Draft->value)
            ->call('save')
            ->assertHasNoErrors();

        $created = Course::query()->where('name', 'دورة رمضان 1448')->sole();

        Livewire::test('pages::courses.index')
            ->call('activate', $created)
            ->assertHasNoErrors();

        $this->assertTrue($created->refresh()->is_current);
        $this->assertFalse($this->course->refresh()->is_current);
    }

    public function test_a_course_cannot_end_before_it_starts(): void
    {
        Livewire::test('pages::courses.index')
            ->call('create')
            ->set('name', 'دورة مقلوبة')
            ->set('starts_on', '2026-10-01')
            ->set('ends_on', '2026-09-01')
            ->call('save')
            ->assertHasErrors(['ends_on']);
    }

    public function test_cloning_from_the_courses_screen_copies_the_previous_structure(): void
    {
        $this->makeCourseCircle('حلقة معاذ بن جبل');

        $next = Course::factory()->create(['institute_id' => $this->institute->id, 'name' => 'الدورة التالية']);

        Livewire::test('pages::courses.index')
            ->call('startClone', $next)
            ->set('cloneSourceId', $this->course->id)
            ->call('cloneStructure')
            ->assertHasNoErrors();

        $this->assertSame(1, $next->courseCircles()->count());
        $this->assertSame(0, $next->courseCircles()->sole()->enrollments()->count());
    }

    public function test_a_shift_stores_its_weekly_days(): void
    {
        Livewire::test('pages::shifts.index')
            ->call('create')
            ->set('name', 'دوام الفجر')
            ->set('starts_at', '05:00')
            ->set('ends_at', '06:30')
            ->set('weekdays', ['1', '3', '5'])
            ->call('save')
            ->assertHasNoErrors();

        $shift = Shift::query()->where('name', 'دوام الفجر')->sole();

        $this->assertSame([1, 3, 5], $shift->weekdays());
        $this->assertSame(['الاثنين', 'الأربعاء', 'الجمعة'], $shift->weekdayLabels());
    }

    public function test_a_shift_can_follow_the_prayer_times(): void
    {
        Livewire::test('pages::shifts.index')
            ->call('create')
            ->set('name', 'بعد العشاء')
            ->set('starts_anchor', 'isha')
            ->set('starts_offset', '15')
            ->set('ends_anchor', 'duration')
            ->set('ends_offset', '60')
            ->set('weekdays', ['0', '2'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('بعد العشاء بـ15 دقيقة ← لمدة 60 دقيقة')
            ->assertSee('اليوم:');

        $shift = Shift::query()->where('name', 'بعد العشاء')->sole();

        $this->assertSame('isha', $shift->starts_anchor->value);
        $this->assertSame(60, $shift->ends_offset);
        // عمودا الساعة يحملان وقتَ يوم الحفظ لتطبيقٍ لم يُحدَّث بعد.
        $this->assertSame(ShiftSchedule::startsOn($shift, today()), substr((string) $shift->starts_at, 0, 5));
    }

    public function test_a_shift_needs_at_least_one_weekday(): void
    {
        Livewire::test('pages::shifts.index')
            ->call('create')
            ->set('name', 'دوام بلا أيام')
            ->set('weekdays', [])
            ->call('save')
            ->assertHasErrors(['weekdays']);
    }

    public function test_a_shift_running_circles_cannot_be_deleted(): void
    {
        $this->makeCourseCircle();

        Livewire::test('pages::shifts.index')
            ->call('delete', $this->shift);

        $this->assertNotSoftDeleted($this->shift);
    }

    public function test_a_new_circle_is_run_in_the_current_course_from_the_same_form(): void
    {
        Livewire::test('pages::circles.index')
            ->call('create')
            ->assertSet('shift_id', null)
            ->set('name', 'حلقة أبي بن كعب')
            ->set('level', 'ثانوي')
            ->set('shift_id', $this->shift->id)
            ->set('room', 'القاعة 3')
            ->set('capacity', '15')
            ->call('save')
            ->assertHasNoErrors();

        $circle = Circle::query()->where('name', 'حلقة أبي بن كعب')->sole();
        $courseCircle = CourseCircle::query()->where('circle_id', $circle->id)->sole();

        $this->assertSame('ثانوي', $circle->level);
        $this->assertSame($this->course->id, $courseCircle->course_id);
        $this->assertSame($this->shift->id, $courseCircle->shift_id);
        $this->assertSame('القاعة 3', $courseCircle->room);
        $this->assertSame(15, $courseCircle->capacity);
    }

    public function test_a_defined_circle_can_be_run_later(): void
    {
        $circle = Circle::factory()->create(['institute_id' => $this->institute->id]);

        Livewire::test('pages::circles.index')
            ->call('startRunning', $circle)
            ->set('shift_id', $this->shift->id)
            ->set('room', 'القاعة 3')
            ->set('capacity', '15')
            ->call('run')
            ->assertHasNoErrors();

        $this->assertSame(15, CourseCircle::query()->where('circle_id', $circle->id)->sole()->capacity);
    }

    public function test_the_circle_level_is_picked_from_a_list(): void
    {
        Livewire::test('pages::circles.index')
            ->call('create')
            ->set('name', 'حلقة')
            ->set('level', 'مستوى مخترع')
            ->set('shift_id', $this->shift->id)
            ->call('save')
            ->assertHasErrors('level');
    }

    public function test_circles_are_reordered_by_dragging(): void
    {
        $first = Circle::factory()->create(['institute_id' => $this->institute->id, 'name' => 'أ', 'sort_order' => 0]);
        $second = Circle::factory()->create(['institute_id' => $this->institute->id, 'name' => 'ب', 'sort_order' => 1]);
        $third = Circle::factory()->create(['institute_id' => $this->institute->id, 'name' => 'ج', 'sort_order' => 2]);

        Livewire::test('pages::circles.index')->call('reorder', $third->uuid, 0);

        $this->assertSame([0, 1, 2], [$third->refresh()->sort_order, $first->refresh()->sort_order, $second->refresh()->sort_order]);
    }

    public function test_starting_to_run_a_circle_picks_no_shift_on_the_admins_behalf(): void
    {
        $circle = Circle::factory()->create(['institute_id' => $this->institute->id]);

        Livewire::test('pages::circles.index')
            ->call('startRunning', $circle)
            ->assertSet('shift_id', null)
            ->call('run')
            ->assertHasErrors(['shift_id' => 'required']);
    }

    public function test_a_running_circle_has_its_shift_room_and_capacity_edited(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $evening = Shift::factory()->create(['course_id' => $this->course->id, 'name' => 'المسائي']);

        Livewire::test('pages::circles.index')
            ->call('edit', $courseCircle->circle)
            ->assertSet('editingCourseCircleId', $courseCircle->id)
            ->set('shift_id', $evening->id)
            ->set('room', 'قاعة 4')
            ->set('capacity', '12')
            ->call('save')
            ->assertHasNoErrors();

        $courseCircle->refresh();
        $this->assertSame($evening->id, $courseCircle->shift_id);
        $this->assertSame('قاعة 4', $courseCircle->room);
        $this->assertSame(12, $courseCircle->capacity);

        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->call('editRun')
            ->assertSet('runRoom', 'قاعة 4')
            ->set('runRoom', '')
            ->set('runCapacity', '')
            ->call('saveRun')
            ->assertHasNoErrors();

        $courseCircle->refresh();
        $this->assertNull($courseCircle->room);
        $this->assertNull($courseCircle->capacity);
    }

    public function test_capacity_below_the_enrolled_count_is_saved_with_a_notice_on_the_circle_screen(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $courseCircle->update(['capacity' => 10]);
        Enrollment::factory()->count(2)->create(['course_circle_id' => $courseCircle->id]);

        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->call('editRun')
            ->set('runCapacity', '1')
            ->call('saveRun')
            ->assertHasNoErrors();

        // الطاقةُ تنبيهٌ لا قيد (1.1.0).
        $this->assertSame(1, $courseCircle->refresh()->capacity);
        $this->assertNotNull($courseCircle->capacityNotice());
    }

    /**
     * حذفُ أستاذٍ يُنهي إسناداته، وصفحةُ الحلقة لا تسقط على إسنادٍ قديمٍ بقي لأستاذٍ محذوف.
     */
    public function test_a_deleted_teacher_leaves_the_circle_and_does_not_break_its_page(): void
    {
        $courseCircle = $this->makeCourseCircle('الإمام مسلم');
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id, 'display_name' => 'أحمد شولح']);
        $assignment = CourseCircleTeacher::create(['course_circle_id' => $courseCircle->id, 'teacher_id' => $teacher->id, 'role' => TeacherRole::Main]);

        $teacher->delete();

        $this->assertNotNull($assignment->refresh()->left_on);

        // إسنادٌ عالقٌ من قبل الإصلاح: يُعاد فتحُه ثم تُفتح الصفحة.
        $assignment->update(['left_on' => null]);

        $this->get(route('circles.show', $courseCircle))->assertOk()->assertDontSee('أحمد شولح');
    }

    /**
     * التسجيلُ ببحثٍ لا بقائمةٍ منسدلة: «احمد» بلا همزة يجد «أحمد»، ويُستبعد من لا يطابق.
     */
    public function test_the_enroll_window_finds_the_student_by_a_tolerant_search(): void
    {
        $courseCircle = $this->makeCourseCircle('الحلقة الأولى');
        $ahmad = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'أحمد', 'family_name' => 'الحلبي']);
        $other = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'زيد', 'family_name' => 'الشامي']);

        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->call('openEnroll')
            ->set('enrollSearch', 'احمد')
            ->assertSee('data-test="enroll-candidate-'.$ahmad->id.'"', false)
            ->assertDontSee('data-test="enroll-candidate-'.$other->id.'"', false)
            ->call('chooseEnrollStudent', $ahmad->id)
            ->call('enroll')
            ->assertHasNoErrors();

        $this->assertTrue($courseCircle->activeEnrollments()->where('student_id', $ahmad->id)->exists());
    }

    public function test_a_student_is_enrolled_and_then_transferred_from_the_circle_screen(): void
    {
        $from = $this->makeCourseCircle('الحلقة الأولى');
        $to = $this->makeCourseCircle('الحلقة الثانية');
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        Livewire::test('pages::circles.show', ['courseCircle' => $from])
            ->set('enrollStudentId', $student->id)
            ->call('enroll')
            ->assertHasNoErrors();

        $this->assertSame(1, $from->activeEnrollments()->count());

        Livewire::test('pages::circles.show', ['courseCircle' => $from])
            ->call('startTransfer', $student)
            ->set('transferTargetId', $to->id)
            ->set('transferReason', 'مستوى أعلى')
            ->call('transfer')
            ->assertHasNoErrors();

        $this->assertSame(0, $from->activeEnrollments()->count());
        $this->assertSame(1, $to->activeEnrollments()->count());

        $transfer = StudentTransfer::query()->sole();
        $this->assertSame($this->admin->id, $transfer->performed_by);
        $this->assertSame('مستوى أعلى', $transfer->reason);
    }

    public function test_enrolling_beyond_capacity_goes_through_with_a_notice(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $courseCircle->update(['capacity' => 1]);

        Enrollment::factory()->create([
            'course_circle_id' => $courseCircle->id,
            'student_id' => Student::factory()->create(['institute_id' => $this->institute->id])->id,
        ]);

        $extra = Student::factory()->create(['institute_id' => $this->institute->id]);

        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->set('enrollStudentId', $extra->id)
            ->call('enroll');

        // الطاقةُ تنبيهٌ لا قيد (1.1.0): يُسجَّل ويُقال إنها تجاوزت.
        $this->assertSame(2, $courseCircle->activeEnrollments()->count());
        $this->assertSame('تجاوزت الحلقةُ طاقتَها الاستيعابية: 2 من 1.', $courseCircle->capacityNotice());
    }

    public function test_withdrawing_a_student_keeps_the_enrollment_row(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        $enrollment = Enrollment::factory()->create([
            'course_circle_id' => $courseCircle->id,
            'student_id' => $student->id,
        ]);

        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->call('withdraw', $enrollment);

        $this->assertSame(EnrollmentStatus::Left, $enrollment->refresh()->status);
        $this->assertNotNull($enrollment->left_on);
    }

    public function test_a_teacher_is_created_and_assigned_to_a_circle(): void
    {
        $courseCircle = $this->makeCourseCircle();

        Livewire::test('pages::teachers.index')
            ->call('create')
            ->set('display_name', 'الأستاذ عبد الله')
            ->set('phone', '0955555555')
            ->set('specialization', 'قراءات')
            ->call('save')
            ->assertHasNoErrors();

        $teacher = Teacher::query()->where('display_name', 'الأستاذ عبد الله')->sole();

        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->set('teacherId', $teacher->id)
            ->set('teacherRole', 'main')
            ->call('assignTeacher')
            ->assertHasNoErrors();

        $assignment = CourseCircleTeacher::query()->sole();

        $this->assertSame($teacher->id, $assignment->teacher_id);
        $this->assertNull($assignment->left_on);

        // تبديلُ الدور يُبقي الإسنادَ نفسَه (1.1.0).
        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->call('switchTeacherRole', $assignment->uuid);
        $this->assertSame(TeacherRole::Assistant, $assignment->refresh()->role);
        $this->assertNull($assignment->left_on);

        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->call('unassignTeacher', $assignment);

        $this->assertNotNull($assignment->refresh()->left_on);
    }

    public function test_the_teacher_form_takes_the_photo_and_custom_fields_and_offers_no_account_button(): void
    {
        Storage::fake('public');
        $field = CustomField::factory()->create(['institute_id' => $this->institute->id, 'entity' => 'teacher', 'type' => 'text']);

        Livewire::test('pages::teachers.index')
            ->call('create')
            ->assertSee('الواصفات المخصّصة')
            ->set('display_name', 'الأستاذ ياسر')
            ->set('photo', UploadedFile::fake()->image('t.jpg'))
            ->set("customFields.{$field->id}", 'مُجاز')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDontSee('توليد حساب دخول');

        $teacher = Teacher::query()->where('display_name', 'الأستاذ ياسر')->sole();

        $this->assertNotNull($teacher->photo_path);
        Storage::disk('public')->assertExists($teacher->photo_path);
        $this->assertSame('مُجاز', $teacher->customFieldValues()->sole()->value);
    }

    public function test_the_circle_form_writes_its_custom_fields(): void
    {
        $field = CustomField::factory()->create(['institute_id' => $this->institute->id, 'entity' => 'circle', 'type' => 'text']);

        Livewire::test('pages::circles.index')
            ->call('create')
            ->assertSee('الواصفات المخصّصة')
            ->set('name', 'حلقة المغرب')
            ->set('shift_id', $this->shift->id)
            ->set("customFields.{$field->id}", 'الطابق الثاني')
            ->call('save')
            ->assertHasNoErrors();

        $circle = Circle::query()->where('name', 'حلقة المغرب')->sole();
        $this->assertSame('الطابق الثاني', $circle->customFieldValues()->sole()->value);

        Livewire::test('pages::circles.index')
            ->call('edit', $circle->uuid)
            ->assertSet("customFields.{$field->id}", 'الطابق الثاني');
    }

    public function test_a_custom_field_generates_its_key_from_the_label(): void
    {
        Livewire::test('pages::custom-fields.index')
            ->call('create')
            ->set('label', 'blood type')
            ->set('type', 'select')
            ->set('optionsText', "A+\nO+\n")
            ->call('save')
            ->assertHasNoErrors();

        // لا حقلَ للمفتاح في الواجهة: يُشتقّ من الاسم، ويُزاد لاحقةً إن سبقته واصفةٌ بالاسم نفسه.
        Livewire::test('pages::custom-fields.index')
            ->call('create')
            ->set('label', 'blood type')
            ->call('save')
            ->assertHasNoErrors();

        $field = CustomField::query()->orderBy('id')->first();

        $this->assertSame('blood_type', $field->key);
        $this->assertSame('blood_type_2', CustomField::query()->orderByDesc('id')->value('key'));
        $this->assertSame(['A+', 'O+'], $field->options);
        $this->assertSame($this->institute->id, $field->institute_id);
    }

    public function test_an_institute_trait_can_be_added_while_seeded_traits_stay_global(): void
    {
        $global = PersonalTrait::factory()->create(['institute_id' => null, 'name' => 'هادئ']);

        Livewire::test('pages::traits.index')
            ->call('create')
            ->set('name', 'محبّ للمسابقات')
            ->set('polarity', 'positive')
            ->call('save')
            ->assertHasNoErrors();

        $added = PersonalTrait::query()->where('name', 'محبّ للمسابقات')->sole();

        $this->assertSame($this->institute->id, $added->institute_id);
        $this->assertNull($global->refresh()->institute_id);
    }

    public function test_a_curriculum_and_its_items_can_be_managed(): void
    {
        Livewire::test('pages::curricula.index')
            ->call('create')
            ->set('name', 'السيرة النبوية')
            ->set('type', 'custom')
            ->call('save')
            ->assertHasNoErrors();

        $curriculum = Curriculum::query()->where('name', 'السيرة النبوية')->sole();

        Livewire::test('pages::curricula.index')
            ->call('createItem', $curriculum)
            ->set('itemName', 'الهجرة إلى المدينة')
            ->call('saveItem')
            ->assertHasNoErrors();

        $this->assertSame('الهجرة إلى المدينة', $curriculum->items()->sole()->name);
    }

    public function test_the_dashboard_counts_the_current_course_enrollments_only(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        Enrollment::factory()->create([
            'course_circle_id' => $courseCircle->id,
            'student_id' => $student->id,
        ]);

        $archived = Course::factory()->create(['institute_id' => $this->institute->id]);
        $archivedShift = Shift::factory()->create(['course_id' => $archived->id]);
        $archivedCircle = CourseCircle::factory()->create([
            'course_id' => $archived->id,
            'shift_id' => $archivedShift->id,
        ]);

        Enrollment::factory()->create([
            'course_circle_id' => $archivedCircle->id,
            'student_id' => Student::factory()->create(['institute_id' => $this->institute->id])->id,
        ]);

        Livewire::test('pages::dashboard')
            ->assertSet('institute.id', $this->institute->id)
            ->assertSee($courseCircle->circle->name);

        $counters = Livewire::test('pages::dashboard')->instance()->counters();

        $this->assertSame(1, $counters['enrolled']);
        $this->assertSame(2, $counters['students']);
    }

    public function test_the_dashboard_counts_the_active_only_links_its_tiles_and_groups_circles_by_shift(): void
    {
        $morning = $this->makeCourseCircle('حلقة الفجر');
        $evening = CourseCircle::factory()->create([
            'course_id' => $this->course->id,
            'shift_id' => Shift::factory()->create(['course_id' => $this->course->id, 'name' => 'الدوام المسائي', 'sort_order' => 9])->id,
        ]);
        $paused = $this->makeCourseCircle('حلقة موقوفة');
        $paused->circle->update(['is_active' => false]);

        Student::factory()->create(['institute_id' => $this->institute->id, 'status' => 'withdrawn']);
        Teacher::factory()->create(['institute_id' => $this->institute->id, 'status' => TeacherStatus::Left]);
        Teacher::factory()->create(['institute_id' => $this->institute->id, 'status' => TeacherStatus::Active]);

        $counters = Livewire::test('pages::dashboard')->instance()->counters();

        $this->assertSame(0, $counters['students'], 'المنسحبُ لا يُعدّ');
        $this->assertSame(1, $counters['teachers'], 'الأستاذُ السابق لا يُعدّ');
        $this->assertSame(2, $counters['circles'], 'الحلقةُ الموقوفة لا تُعدّ');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('students.index', ['circle' => 'none']), false)
            ->assertSee(route('circles.index'), false)
            ->assertSeeInOrder([$morning->shift->name, 'حلقة الفجر', 'الدوام المسائي', $evening->circle->name]);
    }

    public function test_managers_without_an_institute_see_the_setup_prompt(): void
    {
        Institute::query()->forceDelete();

        $this->withSession(['institute_id' => null]);

        $this->get(route('dashboard'))->assertOk()->assertSee('لا يوجد معهد بعد');
    }

    /**
     * من لا معهد مرتبطاً بحسابه لا يُدعى إلى إنشاء معهد — يُخبَر أن حسابه غير مربوط.
     * قبل هذه المرحلة كان السقوط الافتراضي يُدخله «أوّل معهد فعّال» بلا حقّ.
     */
    public function test_users_without_a_linked_institute_are_told_so(): void
    {
        $this->actingAs(User::factory()->create());
        $this->withSession(['institute_id' => null]);

        $this->get(route('dashboard'))->assertOk()->assertSee('حسابك غير مرتبط بمعهد');
    }

    public function test_shifts_traits_and_fields_are_reordered_by_dragging(): void
    {
        $morning = $this->shift;
        $morning->update(['sort_order' => 0]);
        $evening = Shift::factory()->create(['course_id' => $this->course->id, 'sort_order' => 1]);

        Livewire::test('pages::shifts.index')->call('reorder', $evening->uuid, 0);
        $this->assertSame([0, 1], [$evening->refresh()->sort_order, $morning->refresh()->sort_order]);

        $global = PersonalTrait::factory()->create(['institute_id' => null, 'sort_order' => 0]);
        $calm = PersonalTrait::factory()->create(['institute_id' => $this->institute->id, 'sort_order' => 0]);
        $shy = PersonalTrait::factory()->create(['institute_id' => $this->institute->id, 'sort_order' => 1]);

        Livewire::test('pages::traits.index')->call('reorder', $shy->uuid, 0);
        $this->assertSame([0, 1], [$shy->refresh()->sort_order, $calm->refresh()->sort_order]);
        // العامّةُ لا يمسّها ترتيبُ معهد.
        $this->assertSame(0, $global->refresh()->sort_order);
    }

    public function test_curriculum_items_are_reordered_by_dragging_and_keep_their_code(): void
    {
        $curriculum = Curriculum::factory()->create(['institute_id' => $this->institute->id, 'type' => 'custom']);
        $first = CurriculumItem::factory()->create(['curriculum_id' => $curriculum->id, 'sort_order' => 0, 'code' => 'a']);
        $second = CurriculumItem::factory()->create(['curriculum_id' => $curriculum->id, 'sort_order' => 1, 'code' => 'b']);

        Livewire::test('pages::curricula.index')->call('reorderItem', $second->uuid, 0);
        $this->assertSame([0, 1], [$second->refresh()->sort_order, $first->refresh()->sort_order]);

        Livewire::test('pages::curricula.index')
            ->call('editItem', $first)
            ->set('itemName', 'اسمٌ جديد')
            ->call('saveItem')
            ->assertHasNoErrors();

        $first->refresh();
        $this->assertSame('اسمٌ جديد', $first->name);
        $this->assertSame('a', $first->code);
        $this->assertSame(1, $first->sort_order);
    }

    public function test_a_teacher_is_either_continuing_or_former_with_a_work_start_date(): void
    {
        $this->assertSame(['active' => 'مستمر', 'left' => 'أستاذ سابق'], TeacherStatus::options());

        $this->get(route('teachers.index'))
            ->assertOk()
            ->assertSee('تاريخ بدء العمل')
            ->assertDontSee('تاريخ المباشرة');
    }
}
