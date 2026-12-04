<?php

namespace Tests\Feature\Livewire;

use App\Enums\CurriculumType;
use App\Enums\EnrollmentStatus;
use App\Enums\GuardianRelation;
use App\Enums\ProgressStatus;
use App\Models\Curriculum;
use App\Models\CurriculumItem;
use App\Models\CustomField;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\PersonalTrait;
use App\Models\Student;
use App\Models\StudentCurriculumProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

class StudentRegistrationTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_a_new_student_takes_the_institutes_default_gender(): void
    {
        Livewire::test('pages::students.form')->assertSet('gender', 'male');

        Livewire::test('pages::institute.edit')
            ->assertSet('students.default_gender', 'male')
            ->set('students.default_gender', 'female')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('female', $this->institute->refresh()->settings['students']['default_gender']);

        Livewire::test('pages::students.form')->assertSet('gender', 'female');

        // الطالبُ القائم يبقى على جنسه.
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'gender' => 'male']);
        Livewire::test('pages::students.form', ['student' => $student])->assertSet('gender', 'male');
    }

    public function test_the_registration_form_stores_every_section_of_the_paper_form(): void
    {
        $courseCircle = $this->makeCourseCircle('حلقة زيد بن ثابت');

        $calm = PersonalTrait::factory()->create(['institute_id' => null, 'name' => 'هادئ']);
        $shy = PersonalTrait::factory()->create(['institute_id' => null, 'name' => 'خجول']);

        $curriculum = Curriculum::factory()->create(['institute_id' => null, 'name' => 'القرآن الكريم']);
        $firstJuz = CurriculumItem::factory()->create(['curriculum_id' => $curriculum->id, 'name' => 'الجزء الأول']);

        $bloodType = CustomField::factory()->create([
            'institute_id' => $this->institute->id,
            'entity' => 'student',
            'key' => 'blood_type',
            'label' => 'زمرة الدم',
        ]);

        Livewire::test('pages::students.form')
            ->set('registration_date', '2026-09-01')
            ->assertSet('registrationDateHijri', '1448/03/19')
            ->set('first_name', 'عبد الرحمن')
            ->set('father_name', 'سامر')
            ->set('family_name', 'الخطيب')
            ->set('birth_date', '2014-05-11')
            ->set('birth_place', 'دمشق')
            ->set('grade_level', 'الصف السادس الابتدائي')
            ->set('student_job', 'يساعد والده في المحل')
            ->set('phone', '0912345678')
            ->set('permanent_address', 'دمشق - الميدان')
            ->set('current_address', 'دمشق - المزة')
            ->assertSeeHtml('data-test="father-full-name"')
            ->set('father_occupation', 'نجّار')
            ->set('father_phone', '0911111111')
            ->set('mother_first_name', 'هنادي')
            ->set('mother_family_name', ' الشيخ  حسن ')
            ->set('mother_occupation', 'ربّة منزل')
            ->set('mother_phone', '0922222222')
            ->set('family_members_count', '6')
            ->set('student_health_status', 'ضعف في النظر')
            ->set('family_health_status', 'الأب مصاب بالسكري')
            ->set('traitIds', [(string) $calm->id, (string) $shy->id])
            ->set('memorizedItemIds', [(string) $firstJuz->id])
            ->set('customFields', [$bloodType->id => 'O+'])
            ->set('courseCircleId', $courseCircle->id)
            ->set('notes', 'طالب مجتهد')
            ->call('save')
            ->assertHasNoErrors();

        $student = Student::query()->where('first_name', 'عبد الرحمن')->sole();

        $this->assertSame('عبد الرحمن سامر الخطيب', $student->full_name);
        $this->assertSame('1448/03/19', $student->registration_date_hijri);
        $this->assertSame(6, $student->family_members_count);
        $this->assertSame('ضعف في النظر', $student->student_health_status);
        $this->assertSame($this->institute->id, $student->institute_id);

        $this->assertSame('سامر الخطيب', $student->father()?->full_name);
        $this->assertSame('نجّار', $student->father()?->occupation);
        $this->assertSame('هنادي الشيخ حسن', $student->mother()?->full_name);
        $this->assertSame('هنادي', $student->mother()?->first_name);
        $this->assertSame('الشيخ حسن', $student->mother()?->family_name);
        $this->assertSame(['سامر', 'الخطيب'], [$student->father()?->first_name, $student->father()?->family_name]);
        $this->assertSame(
            GuardianRelation::Father->value,
            $student->guardians->firstWhere('full_name', 'سامر الخطيب')->pivot->relation,
        );

        $this->assertEqualsCanonicalizing(
            [$calm->id, $shy->id],
            $student->personalTraits->pluck('id')->all(),
        );

        $progress = StudentCurriculumProgress::query()->where('student_id', $student->id)->sole();
        $this->assertSame($firstJuz->id, $progress->curriculum_item_id);
        $this->assertSame(ProgressStatus::Memorized, $progress->status);

        $this->assertSame('O+', $student->customFieldValues()->sole()->value);

        $enrollment = $student->enrollments()->sole();
        $this->assertSame($courseCircle->id, $enrollment->course_circle_id);
        $this->assertSame(EnrollmentStatus::Active, $enrollment->status);
    }

    /**
     * المعرّفُ رقمُ اسم المستخدم (student1042 ⇒ 1042) لا حقلٌ في الاستمارة، وتاريخُ التسجيل اليومُ افتراضاً
     * وهجريُّه محسوبٌ منه.
     */
    public function test_the_student_id_comes_from_the_username_and_the_hijri_date_from_the_gregorian(): void
    {
        $this->travelTo('2026-10-26 09:00');

        Livewire::test('pages::students.form')
            ->assertDontSeeHtml('wire:model="registration_no"')
            ->assertSet('registration_date', '2026-10-26')
            ->assertSet('registrationDateHijri', '1448/05/15')
            ->set('first_name', 'محمد')
            ->set('father_name', 'أحمد')
            ->set('family_name', 'العلي')
            ->call('save')
            ->assertHasNoErrors();

        $student = Student::query()->where('first_name', 'محمد')->sole();

        $this->assertNotNull($student->user);
        $this->assertSame('student'.$student->registration_no, $student->user->username);
        $this->assertSame('1448/05/15', $student->registration_date_hijri);

        $student->update(['registration_date' => '2026-09-01']);

        $this->assertSame('1448/03/19', $student->refresh()->registration_date_hijri);
    }

    public function test_the_three_part_name_is_required(): void
    {
        Livewire::test('pages::students.form')
            ->set('first_name', '')
            ->call('save')
            ->assertHasErrors(['first_name', 'father_name', 'family_name']);
    }

    public function test_the_father_full_name_is_the_father_name_followed_by_the_family_name(): void
    {
        $this->register('يوسف', 'حسان', 'الأحمد', 'عائشة العلي');

        $this->assertSame('حسان الأحمد', Student::query()->sole()->father()?->full_name);
    }

    public function test_editing_reads_the_mother_name_back_in_its_two_parts(): void
    {
        $student = $this->register('يوسف', 'حسان', 'الأحمد', 'عائشة الشيخ حسن');

        Livewire::test('pages::students.form', ['student' => $student])
            ->assertSee('كنية الأم')
            ->assertDontSee('اسم الأم الكامل')
            ->assertSet('mother_first_name', 'عائشة')
            ->assertSet('mother_family_name', 'الشيخ حسن')
            ->set('mother_family_name', 'العلي')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('عائشة العلي', $student->refresh()->mother()->full_name);
    }

    /**
     * «الأب متوفى» و«الأم متوفاة» في بيانات العائلة الأساسية: تُحفظ في سجلّ الوليّ وتُقرأ عند التعديل.
     */
    public function test_a_deceased_parent_is_recorded_from_the_family_section(): void
    {
        $student = $this->register('يوسف', 'حسان', 'الأحمد', 'عائشة الشيخ حسن');

        Livewire::test('pages::students.form', ['student' => $student])
            ->assertSee('الأب متوفى')
            ->assertSee('الأم متوفاة')
            ->assertSet('father_deceased', false)
            ->set('father_deceased', true)
            ->call('save')
            ->assertHasNoErrors();

        $student->refresh()->load('guardians');
        $this->assertFalse($student->father()->is_alive);
        $this->assertTrue($student->mother()->is_alive);

        Livewire::test('pages::students.form', ['student' => $student])
            ->assertSet('father_deceased', true)
            ->set('father_deceased', false)
            ->set('mother_deceased', true)
            ->call('save')
            ->assertHasNoErrors();

        $student->refresh()->load('guardians');
        $this->assertTrue($student->father()->is_alive);
        $this->assertFalse($student->mother()->is_alive);
    }

    public function test_a_confirmed_sibling_shares_the_guardians_of_the_registered_brother(): void
    {
        $brother = $this->register('محمد', 'حسان', 'الأحمد', 'عائشة العلي', fatherPhone: '0951018624');

        $this->fillForm('إبراهيم', 'حسان', 'الأحمد', 'عائشة العلي')
            ->call('save')
            ->assertSet('siblingPrompt.question', 'هل الطالب إبراهيم حسان الأحمد هو أخ الطالب محمد حسان الأحمد؟')
            ->call('confirmSibling')
            ->assertHasNoErrors()
            ->assertRedirect();

        $ibrahim = Student::query()->where('first_name', 'إبراهيم')->sole();

        $this->assertSame(2, Guardian::query()->count());
        $this->assertTrue($ibrahim->father()->is($brother->father()));
        $this->assertTrue($ibrahim->mother()->is($brother->mother()));
        $this->assertSame('0951018624', $ibrahim->father()->phone);
    }

    public function test_a_declined_sibling_gets_guardians_of_its_own(): void
    {
        $this->register('محمد', 'حسان', 'الأحمد', 'عائشة العلي');

        $this->fillForm('إبراهيم', 'حسان', 'الأحمد', 'عائشة العلي')
            ->call('save')
            ->call('declineSibling')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertSame(4, Guardian::query()->count());
    }

    public function test_a_different_mother_is_not_a_sibling(): void
    {
        $this->register('محمد', 'حسان', 'الأحمد', 'عائشة العلي');

        $this->fillForm('إبراهيم', 'حسان', 'الأحمد', 'خديجة السيد')
            ->call('save')
            ->assertSet('siblingPrompt', [])
            ->assertRedirect();
    }

    public function test_renaming_a_shared_father_gives_the_student_a_father_of_its_own(): void
    {
        $brother = $this->register('محمد', 'حسان', 'الأحمد', 'عائشة العلي');

        $this->fillForm('إبراهيم', 'حسان', 'الأحمد', 'عائشة العلي')->call('save')->call('confirmSibling');

        $ibrahim = Student::query()->where('first_name', 'إبراهيم')->sole();

        Livewire::test('pages::students.form', ['student' => $ibrahim])
            ->set('father_name', 'سامر')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('حسان الأحمد', $brother->refresh()->father()->full_name);
        $this->assertSame('سامر الأحمد', $ibrahim->refresh()->father()->full_name);
        $this->assertTrue($ibrahim->mother()->is($brother->mother()));
    }

    /**
     * @param  string  $mother  اسم الأم ثم كنيتها بعد أول فراغ
     */
    private function fillForm(string $firstName, string $fatherName, string $familyName, string $mother, string $fatherPhone = ''): Testable
    {
        [$motherName, $motherFamilyName] = explode(' ', $mother, 2);

        return Livewire::test('pages::students.form')
            ->set('first_name', $firstName)
            ->set('father_name', $fatherName)
            ->set('family_name', $familyName)
            ->set('mother_first_name', $motherName)
            ->set('mother_family_name', $motherFamilyName)
            ->set('father_phone', $fatherPhone);
    }

    private function register(string $firstName, string $fatherName, string $familyName, string $mother, string $fatherPhone = ''): Student
    {
        $this->fillForm($firstName, $fatherName, $familyName, $mother, $fatherPhone)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('siblingPrompt', []);

        return Student::query()->where('first_name', $firstName)->sole();
    }

    public function test_editing_loads_the_stored_form_and_updates_it(): void
    {
        $student = Student::factory()->create([
            'institute_id' => $this->institute->id,
            'first_name' => 'أنس',
            'grade_level' => 'الصف السابع',
        ]);

        Livewire::test('pages::students.form', ['student' => $student])
            ->assertSet('first_name', 'أنس')
            ->assertSet('grade_level', 'الصف السابع')
            ->set('grade_level', 'الصف الثامن')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('الصف الثامن', $student->refresh()->grade_level);
        $this->assertSame(1, Student::query()->where('institute_id', $this->institute->id)->count());
    }

    /**
     * القرآنُ بأجزائه شريطُ أسنانٍ يُضغط، والمتونُ وما سواها مربّعاتُها — وكلاهما على `memorizedItemIds`.
     */
    public function test_the_quran_is_picked_on_the_juz_bar_and_other_curricula_by_checkbox(): void
    {
        $quran = Curriculum::factory()->create(['institute_id' => null, 'type' => CurriculumType::Quran, 'name' => 'القرآن الكريم']);
        $juzItems = collect(range(1, 30))->map(fn (int $juz) => CurriculumItem::factory()->create([
            'curriculum_id' => $quran->id, 'name' => "الجزء {$juz}", 'sort_order' => $juz, 'meta' => ['juz' => $juz],
        ]));
        $mutun = Curriculum::factory()->create(['institute_id' => null, 'type' => CurriculumType::Mutun, 'name' => 'المتون']);
        CurriculumItem::factory()->create(['curriculum_id' => $mutun->id, 'name' => 'البيقونية']);

        $html = Livewire::test('pages::students.form')
            ->assertSeeHtml('data-test="juz-picker"')
            ->assertSeeHtml('aria-label="الجزء 30"')
            ->assertSee('البيقونية')
            ->html();

        // مجموعةُ مربّعاتٍ واحدة: للمتون، لا للأجزاء.
        $this->assertSame(1, substr_count($html, 'wire:model.self="memorizedItemIds"'));

        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        Livewire::test('pages::students.form', ['student' => $student])
            ->set('memorizedItemIds', [$juzItems[0]->id, $juzItems[29]->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [$juzItems[0]->id, $juzItems[29]->id],
            StudentCurriculumProgress::query()->where('student_id', $student->id)->where('status', ProgressStatus::Memorized)->pluck('curriculum_item_id')->all(),
        );
    }

    public function test_unselecting_a_memorized_item_resets_it_without_losing_the_row(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $curriculum = Curriculum::factory()->create(['institute_id' => null]);
        $item = CurriculumItem::factory()->create(['curriculum_id' => $curriculum->id]);

        StudentCurriculumProgress::create([
            'student_id' => $student->id,
            'curriculum_item_id' => $item->id,
            'status' => ProgressStatus::Memorized,
            'notes' => 'أتمّه في رمضان',
        ]);

        Livewire::test('pages::students.form', ['student' => $student])
            ->assertSet('memorizedItemIds', [(string) $item->id])
            ->set('memorizedItemIds', [])
            ->call('save')
            ->assertHasNoErrors();

        $progress = StudentCurriculumProgress::query()->where('student_id', $student->id)->sole();

        $this->assertSame(ProgressStatus::NotStarted, $progress->status);
        $this->assertSame('أتمّه في رمضان', $progress->notes);
    }

    public function test_the_index_filters_students_by_search_and_circle(): void
    {
        $courseCircle = $this->makeCourseCircle();

        $enrolled = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'بلال']);
        $other = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'حمزة']);

        Enrollment::factory()->create([
            'course_circle_id' => $courseCircle->id,
            'student_id' => $enrolled->id,
        ]);

        Livewire::test('pages::students.index')
            ->set('search', 'بلال')
            ->assertSee('بلال')
            ->assertDontSee('حمزة')
            ->set('search', '')
            ->set('courseCircleId', (string) $courseCircle->id)
            ->assertSee($enrolled->full_name)
            ->assertDontSee($other->full_name);
    }
}
