<?php

namespace Tests\Feature;

use App\Actions\AssignUserRole;
use App\Enums\PanelRole;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\InstituteWorkbookLayout;
use App\Support\XlsxReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsImportWorkbook;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ م.11.2b — مساراتُ الطلب كاملةً في `per_institute`، على ملفّاتٍ حقيقية: الدخول، و bootstrap، والمزامنة
 * سحباً ودفعاً، واللوحة. كلُّ طلبٍ يبدأ على المركزية (RequestHandled ← InstituteDatabase::reset) كما في
 * الإنتاج، ويحسم ملفَّ معهده بنفسه.
 */
class PerInstituteRequestPathsTest extends TestCase
{
    use BuildsImportWorkbook, UsesInstituteFiles;

    private const string PASSWORD = 'كلمة-سر-الاختبار-1';

    private Institute $institute;

    private Institute $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        $this->institute = $this->createInstituteWithFile('معهد النور');
        $this->other = $this->createInstituteWithFile('معهد الفرقان');
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_a_teacher_logs_in_and_bootstraps_inside_their_institute_file(): void
    {
        $teacher = $this->teacherAccount($this->institute);

        $login = $this->postJson('/api/v1/auth/login', [
            'username' => $teacher->username,
            'password' => self::PASSWORD,
            'device_name' => 'هاتف الأستاذ',
        ]);

        $login->assertOk();
        $this->assertContains('teacher', $login->json('user.roles'));
        $this->assertNull($this->instituteDatabases()->current(), 'الطلبُ ينتهي على المركزية');

        $this->withToken($login->json('token'))
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('institute.uuid', $this->institute->uuid);
    }

    public function test_the_sync_pull_streams_this_institutes_file(): void
    {
        $token = $this->tokenFor($this->teacherAccount($this->institute));

        $response = $this->withToken($token)->getJson('/api/v1/sync/pull?since=0&app=teacher');

        $response->assertOk();
        $rows = collect($response->json('changes'))->pluck('row_uuid');

        $this->assertContains($this->institute->uuid, $rows, 'إنشاءُ المعهد أوّلُ تيّاره');
        $this->assertNotContains($this->other->uuid, $rows);
    }

    public function test_the_table_snapshot_reads_this_institutes_file(): void
    {
        $token = $this->tokenFor($this->teacherAccount($this->institute));
        $mine = $this->instituteDatabases()->run($this->institute, fn (): Student => Student::factory()->create(['institute_id' => $this->institute->id]));
        $theirs = $this->instituteDatabases()->run($this->other, fn (): Student => Student::factory()->create(['institute_id' => $this->other->id]));

        $uuids = collect($this->withToken($token)->getJson('/api/v1/sync/snapshot?table=students')->assertOk()->json('rows'))->pluck('uuid');

        $this->assertContains($mine->uuid, $uuids);
        $this->assertNotContains($theirs->uuid, $uuids);
    }

    public function test_a_supervisor_pushes_a_student_who_lands_in_the_file_with_a_central_account(): void
    {
        $token = $this->tokenFor($this->administrator($this->institute, PanelRole::Supervisor));
        $studentUuid = (string) Str::uuid7();

        $this->withToken($token)->postJson('/api/v1/sync/push', [
            'operations' => [[
                'op_uuid' => (string) Str::uuid7(),
                'type' => 'student.save',
                'uuid' => $studentUuid,
                'student' => [
                    'first_name' => 'عمر', 'father_name' => 'خالد', 'family_name' => 'الحسن',
                    'gender' => 'male', 'status' => 'active',
                ],
                'guardians' => [
                    'father' => ['first_name' => 'خالد', 'family_name' => 'الحسن', 'phone' => null],
                ],
            ]],
        ])->assertOk();

        $student = $this->instituteDatabases()->run($this->institute, fn (): ?Student => Student::query()->where('uuid', $studentUuid)->first());

        $this->assertNotNull($student, 'الطالبُ في ملف معهده');
        $this->assertNotNull($student->user_id, 'وحسابُه وُلّد معه');
        $this->assertSame([$this->institute->id], User::query()->findOrFail($student->user_id)->instituteIds(), 'ودورُه في المركزية مربوطٌ بمعهده');
        $this->assertSame(0, $this->instituteDatabases()->run($this->other, fn (): int => Student::query()->count()), 'ولا أثرَ له في ملفٍّ آخر');
    }

    public function test_a_token_cannot_open_another_institutes_file(): void
    {
        $token = $this->tokenFor($this->teacherAccount($this->institute));

        $this->withToken($token)
            ->withHeader('X-Institute', $this->other->uuid)
            ->getJson('/api/v1/bootstrap')
            ->assertForbidden();
    }

    public function test_an_account_without_an_institute_logs_in_but_reaches_no_data(): void
    {
        $orphan = User::factory()->create(['password' => self::PASSWORD]);

        $token = $this->tokenFor($orphan);

        $this->withToken($token)->getJson('/api/v1/bootstrap')->assertStatus(422);
    }

    public function test_the_admin_panel_renders_inside_the_institute_file(): void
    {
        $admin = $this->administrator($this->institute, PanelRole::Admin);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('students.index'))->assertOk();
        $this->actingAs($admin)->get(route('circles.index'))->assertOk();
    }

    /**
     * ✅ م.11.6 — «أنشئ معهدك» في هذا التخطيط: المعهدُ الجديد بملفّه، وحسابُ مديره في المركزية، وتوكنُه يفتح ملفَّه.
     */
    public function test_a_self_signup_gets_its_own_file_and_opens_it(): void
    {
        $response = $this->postJson('/api/v1/signup', [
            'institute_name' => 'مسجد الرحمن', 'manager_first_name' => 'محمود', 'manager_last_name' => 'الحلبي',
            'phone' => '0944123456', 'governorate' => 'damascus', 'area' => 'المزة', 'audience' => 'male',
            'username' => 'abu.mahmoud', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
            'terms' => true, 'device_name' => 'هاتف المدير',
        ])->assertCreated();

        $institute = Institute::query()->where('name', 'مسجد الرحمن')->sole();
        $this->assertFileExists($this->instituteDatabases()->path($institute));

        $this->withToken($response->json('token'))->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('institute.uuid', $institute->uuid);
    }

    public function test_the_panel_sign_in_form_works_against_the_central_database(): void
    {
        $admin = $this->administrator($this->institute, PanelRole::Admin);

        $this->post('/login', ['username' => $admin->username, 'password' => self::PASSWORD])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_the_panel_shows_only_the_working_institutes_file(): void
    {
        $developer = User::factory()->create();
        $developer->assignGlobalRole(PanelRole::Developer->value);

        $this->instituteDatabases()->run($this->institute, fn () => Teacher::factory()->create(['institute_id' => $this->institute->id, 'display_name' => 'أستاذ النور']));
        $this->instituteDatabases()->run($this->other, fn () => Teacher::factory()->create(['institute_id' => $this->other->id, 'display_name' => 'أستاذ الفرقان']));

        // مبدّلُ المعاهد يثبّت المعهدَ في الجلسة (PanelScope::activate) — وملفُّه يتبعه.
        $this->actingAs($developer)->withSession(['institute_id' => $this->other->id])
            ->get(route('teachers.index'))
            ->assertOk()
            ->assertSee('أستاذ الفرقان')
            ->assertDontSee('أستاذ النور');

        $this->actingAs($developer)->withSession(['institute_id' => $this->institute->id])
            ->get(route('teachers.index'))
            ->assertOk()
            ->assertSee('أستاذ النور')
            ->assertDontSee('أستاذ الفرقان');
    }

    /**
     * ✅ م.11.8b — المديرُ يضيف إلى معهده من Excel عبر التطبيق: يُكتب في ملفّه وحده، ثم يصدّره من ملفّه.
     */
    public function test_a_director_imports_a_workbook_into_their_own_file_and_exports_it(): void
    {
        $token = $this->tokenFor($this->administrator($this->institute, PanelRole::Admin));

        $sheets = $this->workbook();
        unset($sheets['المعهد']);
        $path = tempnam(sys_get_temp_dir(), 'own').'.xlsx';
        InstituteWorkbookLayout::write($path, $sheets);
        $upload = UploadedFile::fake()->createWithContent('institute.xlsx', (string) file_get_contents($path));

        $this->withToken($token)
            ->post('/api/v1/admin/institute/workbook/import', ['file' => $upload], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported', true);

        $this->assertSame(4, $this->instituteDatabases()->run($this->institute, fn (): int => Student::query()->count()));
        $this->assertSame(0, $this->instituteDatabases()->run($this->other, fn (): int => Student::query()->count()));

        $export = $this->withToken($token)->get('/api/v1/admin/institute/workbook/export')->assertOk();
        $exported = XlsxReader::read($export->baseResponse->getFile()->getPathname());
        $this->assertArrayHasKey('الإمام النووي', $exported, 'ورقةٌ لكل حلقةٍ من ملفّ المعهد');
    }

    private function teacherAccount(Institute $institute): User
    {
        // GenerateAccount (مراقبُ الأستاذ) يولّد الحساب في المركزية ودورَه في معهده.
        $teacher = $this->instituteDatabases()->run($institute, fn (): Teacher => Teacher::factory()->create(['institute_id' => $institute->id]));

        $user = User::query()->findOrFail($teacher->user_id);
        $user->forceFill(['password' => self::PASSWORD])->save();

        return $user;
    }

    private function administrator(Institute $institute, PanelRole $role): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->app->make(AssignUserRole::class)->system($user, $role, $institute);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'username' => $user->username,
            'password' => self::PASSWORD,
            'device_name' => 'جهاز الاختبار',
        ]);

        $response->assertOk();
        DB::purge('sqlite');

        return (string) $response->json('token');
    }
}
