<?php

namespace Tests\Feature;

use App\Models\Circle;
use App\Models\InstituteEvent;
use App\Models\Student;
use App\Models\User;
use App\Support\InstituteWorkbookLayout;
use App\Support\XlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Concerns\BuildsImportWorkbook;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.11.8b — المديرُ يدير بياناتِ معهده في Excel بنفسه: يصدّرها، ويتحقّق من مصنّفٍ بلا كتابة، ثم يضيفه.
 * والإضافةُ ميزةٌ يطفئها الفريق (`import`)، والتصديرُ يبقى.
 */
class InstituteSelfServiceDataTest extends TestCase
{
    use BuildsImportWorkbook, BuildsInstitute, RefreshDatabase;

    public function test_the_director_downloads_the_template_and_their_own_institute(): void
    {
        $this->buildInstitute();

        $this->get(route('institute.data'))->assertOk()->assertSee('تصدير المعهد')->assertSee('الإضافة من Excel');
        $this->get(route('dashboard'))->assertSee('الاستيراد والتصدير');

        $export = $this->get(route('institute.data.export'))->assertOk();
        $this->assertStringContainsString('attachment', (string) $export->headers->get('content-disposition'));
        $this->assertArrayHasKey('المعهد', XlsxReader::read($export->baseResponse->getFile()->getPathname()));

        $template = $this->get(route('institute.data.template'))->assertOk();
        $this->assertArrayHasKey('تعليمات', XlsxReader::read($template->baseResponse->getFile()->getPathname()));
    }

    public function test_checking_writes_nothing_and_importing_adds_to_the_institute(): void
    {
        $this->buildInstitute();
        $upload = $this->upload();

        Livewire::test('pages::institute.data')
            ->set('workbook', $upload)
            ->call('checkWorkbook')
            ->assertSet('report.checked', true)
            ->assertSet('report.errors', [])
            ->assertSee('المصنّف سليم');

        $this->assertSame(0, Student::query()->count());

        Livewire::test('pages::institute.data')
            ->set('workbook', $upload)
            ->call('importWorkbook')
            ->assertSet('report.imported', true);

        $this->assertSame(4, Student::query()->where('institute_id', $this->institute->id)->count());
        $this->assertSame(3, Circle::query()->where('institute_id', $this->institute->id)->count());

        $event = InstituteEvent::query()->sole();
        $this->assertSame(InstituteEvent::WORKBOOK_IMPORTED, $event->event);
        $this->assertSame($this->admin->id, $event->actor_user_id);
        $this->assertStringContainsString('استورد المديرُ من Excel', $event->label());
    }

    public function test_a_circle_that_already_exists_is_listed_and_nothing_is_added(): void
    {
        $this->buildInstitute();
        Circle::factory()->create(['institute_id' => $this->institute->id, 'name' => 'الإمام النووي']);

        Livewire::test('pages::institute.data')
            ->set('workbook', $this->upload())
            ->call('importWorkbook')
            ->assertSet('report.imported', false)
            ->assertSee('موجودةٌ أصلاً');

        $this->assertSame(0, Student::query()->count());
        $this->assertSame(0, InstituteEvent::query()->count());
    }

    public function test_switching_the_import_feature_off_keeps_the_export(): void
    {
        $this->buildInstitute();
        $this->institute->forceFill(['features' => ['import' => false]])->save();

        $this->get(route('institute.data'))->assertOk()->assertSee('تصدير المعهد')->assertDontSee('الإضافة من Excel');
        $this->get(route('institute.data.template'))->assertForbidden();
        $this->get(route('institute.data.export'))->assertOk();

        Livewire::test('pages::institute.data')
            ->set('workbook', $this->upload())
            ->call('importWorkbook')
            ->assertForbidden();

        $this->assertSame(0, Student::query()->count());
    }

    public function test_a_supervisor_has_neither(): void
    {
        $this->buildInstitute();
        $supervisor = User::factory()->create();
        $this->assignRole($supervisor, 'supervisor');
        $this->actingAs($supervisor);

        $this->get(route('institute.data'))->assertForbidden();
        $this->get(route('institute.data.export'))->assertForbidden();
    }

    public function test_the_app_checks_then_imports_and_exports_through_the_api(): void
    {
        $this->buildInstitute();
        Sanctum::actingAs($this->admin, ['*']);

        $this->post('/api/v1/admin/institute/workbook/import', ['file' => $this->upload(), 'dry_run' => '1'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported', false)
            ->assertJsonPath('data.errors', [])
            ->assertJsonPath('data.counts.0.label', fn ($label) => is_string($label) && $label !== '');

        $this->assertSame(0, Student::query()->count());

        $this->post('/api/v1/admin/institute/workbook/import', ['file' => $this->upload()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported', true);

        $this->assertSame(4, Student::query()->where('institute_id', $this->institute->id)->count());

        // المصنّفُ نفسُه مرّةً ثانية: حلقاتُه صارت موجودة، فيُرفض كلُّه بأخطائه.
        $this->post('/api/v1/admin/institute/workbook/import', ['file' => $this->upload()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported', false)
            ->assertJsonPath('data.errors.0', fn ($error) => str_contains((string) $error, 'موجودةٌ أصلاً'));

        $this->get('/api/v1/admin/institute/workbook/export')->assertOk();
        $this->get('/api/v1/admin/institute/workbook/template')->assertOk();
    }

    public function test_the_api_refuses_what_is_not_a_workbook(): void
    {
        $this->buildInstitute();
        Sanctum::actingAs($this->admin, ['*']);

        $this->post('/api/v1/admin/institute/workbook/import', ['file' => UploadedFile::fake()->create('notes.txt', 3)], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    private function upload(): UploadedFile
    {
        $sheets = $this->workbook();
        unset($sheets['المعهد']);

        $path = tempnam(sys_get_temp_dir(), 'own').'.xlsx';
        InstituteWorkbookLayout::write($path, $sheets);

        return UploadedFile::fake()->createWithContent('institute.xlsx', (string) file_get_contents($path));
    }
}
