<?php

namespace Tests\Feature;

use App\Actions\CloseOwnInstitute;
use App\Actions\SetInstituteStatus;
use App\Enums\InstituteStatus;
use App\Models\Circle;
use App\Models\Institute;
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
        // ✅ 2026-11-30 — بلا كلمات مرور: تُصدَر من «بيانات الدخول» (260 كلمةً كاملة الكلفة تجاوزت مهلة الطلب).
        $this->assertSame([null], Student::query()->with('user')->get()->map(fn (Student $student) => $student->user->generated_password)->unique()->values()->all());

        $event = InstituteEvent::query()->sole();
        $this->assertSame(InstituteEvent::WORKBOOK_IMPORTED, $event->event);
        $this->assertSame($this->admin->id, $event->actor_user_id);
        $this->assertStringContainsString('استورد المديرُ من Excel', $event->label());
    }

    /**
     * 🔒 المديرُ لا يُنشئ معهداً من الإضافة: مصنّفٌ تسمّي ورقةُ «المعهد» فيه معهداً آخر (ومعه إعداداتٌ وألوان)
     * يُضاف إلى معهد المدير نفسِه، فلا معهدَ جديد، ولا يتغيّر اسمُ معهده ولا إعداداتُه — من اللوحة ولا من التطبيق.
     */
    public function test_a_workbook_naming_another_institute_still_adds_to_the_directors_own(): void
    {
        $this->buildInstitute();
        $name = $this->institute->name;
        $settings = $this->institute->settings;

        Livewire::test('pages::institute.data')
            ->set('workbook', $this->upload(withInstituteSheet: true))
            ->call('importWorkbook')
            ->assertSet('report.imported', true);

        $this->assertSame(1, Institute::query()->count());
        $this->assertDatabaseMissing('institutes', ['name' => 'معهد التجربة']);
        $this->assertSame($name, $this->institute->refresh()->name);
        $this->assertSame($settings, $this->institute->settings);
        $this->assertSame(4, Student::query()->where('institute_id', $this->institute->id)->count());

        // والتطبيقُ كذلك: مصنّفٌ ثانٍ بحلقاتٍ أخرى، واسمِ معهدٍ آخر، يذهب إلى معهد صاحب الحساب.
        Sanctum::actingAs($this->admin, ['*']);
        $this->post('/api/v1/admin/institute/workbook/import', ['file' => $this->upload(withInstituteSheet: true, circlePrefix: 'ب ')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported', true);

        $this->assertSame(1, Institute::query()->count());
        $this->assertSame(8, Student::query()->where('institute_id', $this->institute->id)->count());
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

    // ✅ م.11.8c — الإغلاق: بكتابة الاسم، يُؤرشف الآن ويُخرج أهلَه، ويُحذف بعد المهلة ما لم يعده الفريق.

    public function test_closing_needs_the_institutes_exact_name(): void
    {
        $this->buildInstitute();

        Livewire::test('pages::institute.data')
            ->set('closeConfirmation', 'اسمٌ آخر')
            ->call('closeInstitute')
            ->assertHasErrors('closeConfirmation');

        $this->assertSame(InstituteStatus::Active, $this->institute->refresh()->status);
        $this->assertSame(0, InstituteEvent::query()->count());
    }

    public function test_the_director_closes_the_institute_and_is_signed_out(): void
    {
        $this->buildInstitute();
        $this->travelTo(now()->setDate(2026, 11, 24));

        Livewire::test('pages::institute.data')
            ->set('closeConfirmation', '  '.$this->institute->name.' ')
            ->set('closeReason', 'انتهى نشاطُ المسجد')
            ->call('closeInstitute')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertSame(InstituteStatus::Archived, $this->institute->refresh()->status);

        $closed = InstituteEvent::query()->where('event', InstituteEvent::CLOSE_REQUESTED)->sole();
        $this->assertEquals(['reason' => 'انتهى نشاطُ المسجد', 'purge_after' => '2026-12-24'], $closed->data);
        $this->assertSame($this->admin->id, $closed->actor_user_id);
        $this->assertStringContainsString('أغلق المديرُ المعهد', $closed->label());
        $this->assertSame(1, InstituteEvent::query()->where('event', InstituteEvent::STATUS_CHANGED)->count());

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_team_brings_a_closed_institute_back_by_activating_it(): void
    {
        $this->buildInstitute();
        $this->app->make(CloseOwnInstitute::class)->handle($this->admin, $this->institute, $this->institute->name);

        $team = User::factory()->create();
        $team->assignGlobalRole('developer');
        $this->app->make(SetInstituteStatus::class)->handle($team, $this->institute->refresh(), InstituteStatus::Active);

        $this->assertTrue($this->institute->refresh()->isOperational());
        $this->get(route('institute.data'))->assertOk();
    }

    public function test_the_app_closes_through_the_api_and_is_refused_afterwards(): void
    {
        $this->buildInstitute();
        Sanctum::actingAs($this->admin, ['*']);

        $this->postJson('/api/v1/admin/institute/close', ['confirmation' => 'خطأ'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('confirmation');

        $this->postJson('/api/v1/admin/institute/close', ['confirmation' => $this->institute->name])
            ->assertOk()
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.purge_after', now()->addDays(30)->toDateString());

        $this->getJson('/api/v1/admin/institute')
            ->assertForbidden()
            ->assertJsonPath('code', 'institute_archived');
    }

    public function test_a_supervisor_cannot_close_the_institute(): void
    {
        $this->buildInstitute();
        $supervisor = User::factory()->create();
        $this->assignRole($supervisor, 'supervisor');
        Sanctum::actingAs($supervisor, ['*']);

        $this->postJson('/api/v1/admin/institute/close', ['confirmation' => $this->institute->name])->assertForbidden();
        $this->assertSame(InstituteStatus::Active, $this->institute->refresh()->status);
    }

    /**
     * @param  bool  $withInstituteSheet  يُبقي ورقة «المعهد» باسم معهدٍ آخر وإعداداتِه — بلا بند «الدورة» فتُختار الجارية
     * @param  string  $circlePrefix  يسبق أسماءَ الحلقات، لمصنّفٍ ثانٍ لا تتكرّر حلقاتُه
     */
    private function upload(bool $withInstituteSheet = false, string $circlePrefix = ''): UploadedFile
    {
        $sheets = $this->workbook();

        if ($withInstituteSheet) {
            $sheets['المعهد'] = array_values(array_filter($sheets['المعهد'], fn (array $row) => ! str_contains((string) $row[0], 'الدورة')));
        } else {
            unset($sheets['المعهد']);
        }

        if ($circlePrefix !== '') {
            foreach ($sheets['الحلقات'] as $index => $row) {
                if ($index > 0) {
                    $sheets['الحلقات'][$index][0] = $circlePrefix.$row[0];
                }
            }

            foreach ($sheets['الطلاب'] as $index => $row) {
                if ($index > 0 && filled($row[9] ?? null)) {
                    $sheets['الطلاب'][$index][9] = $circlePrefix.$row[9];
                }
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'own').'.xlsx';
        InstituteWorkbookLayout::write($path, $sheets);

        return UploadedFile::fake()->createWithContent('institute.xlsx', (string) file_get_contents($path));
    }
}
