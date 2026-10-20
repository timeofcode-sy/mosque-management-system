<?php

namespace Tests\Feature\Actions;

use App\Actions\ImportInstitute;
use App\Models\Institute;
use App\Models\Student;
use App\Models\User;
use App\Support\InstituteWorkbookLayout;
use App\Support\XlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * مصنّفُ المعهد بترتيب الحلقات (ورقةٌ لكل حلقةٍ بطلابها): النموذجُ الفارغ يُملأ فيُستورد، والتصديرُ يُعاد استيرادُه،
 * وكلاهما من صفحة المعاهد.
 */
class InstituteWorkbookLayoutTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    public function test_the_blank_template_once_filled_imports_the_whole_institute(): void
    {
        $this->buildInstitute();

        $result = app(ImportInstitute::class)->handle($this->roundTrip($this->filledTemplate()));

        $this->assertSame([], $result['errors']);
        // ولا تنبيهَ على الأخ الثاني الذي ترك بيانات وليّيه فارغة — الفارغُ ليس خلافاً.
        $this->assertSame([], array_filter($result['warnings'], fn (string $warning) => str_contains($warning, 'تخالف')));

        $institute = Institute::query()->where('name', 'معهد النور التجريبي')->sole();
        $zaid = $institute->students()->where('first_name', 'زيد')->sole();
        $amr = $institute->students()->where('first_name', 'عمرو')->sole();
        $sara = $institute->students()->where('first_name', 'سارة')->sole();

        // اسمُ الورقة اسمُ الحلقة، وأستاذُها من رأسها.
        $this->assertSame('حلقة الفرقان', $zaid->activeEnrollment()->courseCircle->circle->name);
        $this->assertSame('أحمد الخطيب', $zaid->activeEnrollment()->courseCircle->teachers()->sole()->display_name);
        // «بلا حلقة»: طالبٌ بلا تسجيل.
        $this->assertNull($sara->activeEnrollment());
        // الأخوان برمزَي الأب والأم نفسَيهما يتشاركان وليَّي الأمر — وإن تُركت بياناتُهما فارغةً في سطر الثاني.
        $this->assertTrue($zaid->father()->is($amr->father()));
        $this->assertTrue($zaid->mother()->is($amr->mother()));
        $this->assertSame('0944111222', $amr->father()->phone);
    }

    public function test_the_per_circle_export_imports_back_as_the_same_institute(): void
    {
        $this->buildInstitute();
        app(ImportInstitute::class)->handle($this->filledTemplate());
        $source = Institute::query()->where('name', 'معهد النور التجريبي')->sole();

        $this->actAsSuperAdmin();
        $response = $this->get(route('institutes.export', $source))->assertOk();

        $sheets = XlsxReader::read($response->baseResponse->getFile()->getPathname());

        $this->assertArrayHasKey('حلقة الفرقان', $sheets);
        $this->assertArrayHasKey(InstituteWorkbookLayout::SHEET_UNASSIGNED, $sheets);
        $this->assertArrayNotHasKey('الطلاب', $sheets);

        $sheets['المعهد'][1][1] = 'معهد النور الثاني';
        $result = app(ImportInstitute::class)->handle($sheets, dryRun: true);

        $this->assertSame([], $result['errors']);
        $this->assertSame(3, $result['counts']['الطلاب']);
        $this->assertSame(2, $result['counts']['المسجّلون في حلقات']);
    }

    public function test_the_institutes_page_offers_the_template_and_imports_an_uploaded_workbook(): void
    {
        $this->buildInstitute();
        $this->actAsSuperAdmin();

        $template = $this->get(route('institutes.template'))->assertOk();
        $this->assertStringContainsString('attachment', (string) $template->headers->get('content-disposition'));
        $this->assertArrayHasKey('تعليمات', XlsxReader::read($template->baseResponse->getFile()->getPathname()));

        $path = tempnam(sys_get_temp_dir(), 'filled').'.xlsx';
        InstituteWorkbookLayout::write($path, $this->filledTemplate());
        $upload = UploadedFile::fake()->createWithContent('institute.xlsx', (string) file_get_contents($path));

        Livewire::test('pages::institutes.index')
            ->call('openImport')
            ->set('workbook', $upload)
            ->call('checkWorkbook')
            ->assertSet('importReport.checked', true)
            ->assertSet('importReport.errors', [])
            ->assertSee('المصنّف سليم');

        $this->assertSame(0, Institute::query()->where('name', 'معهد النور التجريبي')->count());

        Livewire::test('pages::institutes.index')
            ->set('workbook', $upload)
            ->call('importWorkbook')
            ->assertSet('importReport.imported', 'معهد النور التجريبي');

        $this->assertSame(3, Student::query()->whereHas('institute', fn ($query) => $query->where('name', 'معهد النور التجريبي'))->count());
    }

    /**
     * النموذجُ الفارغ كما يملؤه معهد: بياناتُه، وأستاذ، وحلقةٌ فيها أخوان، وطالبةٌ بلا حلقة.
     *
     * @return array<string, list<list<?string>>>
     */
    private function filledTemplate(): array
    {
        $sheets = InstituteWorkbookLayout::template();
        $set = function (array &$rows, string $key, string $value): void {
            foreach ($rows as $index => $row) {
                if (($row[0] ?? null) === $key) {
                    $rows[$index][1] = $value;

                    return;
                }
            }
        };

        $set($sheets['المعهد'], 'الاسم', 'معهد النور التجريبي');
        $set($sheets['المعهد'], 'بداية الدورة', '2026-10-01');
        $set($sheets['المعهد'], 'نهاية الدورة', '2027-01-31');
        $sheets['الأساتذة'][] = ['أحمد الخطيب', '0933123456'];

        $circle = $sheets['حلقة 1'];
        $set($circle, 'الأستاذ', 'أحمد الخطيب');
        $row = fn (array $values) => array_map(fn (string $column) => $values[$column] ?? null, InstituteWorkbookLayout::STUDENT_COLUMNS);
        $circle[] = $row(['الاسم' => 'زيد', 'اسم الأب' => 'محمد', 'الكنية' => 'الحلبي', 'الجنس' => 'ذكر', 'رمز الأب' => 'أ1', 'رمز الأم' => 'م1', 'جوال الأب' => '0944111222', 'اسم الأم' => 'هند', 'كنية الأم' => 'الشامي', 'الأجزاء المحفوظة' => '30، 29']);
        $circle[] = $row(['الاسم' => 'عمرو', 'اسم الأب' => 'محمد', 'الكنية' => 'الحلبي', 'الجنس' => 'ذكر', 'رمز الأب' => 'أ1', 'رمز الأم' => 'م1']);
        unset($sheets['حلقة 1'], $sheets['حلقة 2']);
        $sheets = [...$sheets, 'حلقة الفرقان' => $circle];

        $sheets[InstituteWorkbookLayout::SHEET_UNASSIGNED][] = $row(['الاسم' => 'سارة', 'اسم الأب' => 'علي', 'الكنية' => 'سكر', 'الجنس' => 'أنثى', 'تاريخ الولادة' => '2015-03-20']);

        return $sheets;
    }

    /**
     * يكتب المصنّفَ بشكله الكامل ثم يقرؤه — فالاختبارُ يمرّ بما يمرّ به ملفٌّ حقيقيّ (حدود، قوائم، سطورٌ فارغة).
     *
     * @param  array<string, list<list<?string>>>  $sheets
     * @return array<string, list<list<?string>>>
     */
    private function roundTrip(array $sheets): array
    {
        $path = tempnam(sys_get_temp_dir(), 'layout').'.xlsx';
        InstituteWorkbookLayout::write($path, $sheets, pad: 10);

        return XlsxReader::read($path);
    }

    private function actAsSuperAdmin(): void
    {
        $user = User::factory()->create();
        $user->assignGlobalRole('super_admin');

        $this->actingAs($user);
        $this->withSession(['institute_id' => $this->institute->id]);
    }
}
